<?php

namespace FreePBX\modules;

require_once __DIR__ . '/autoload.php';

use BMO;
use FreePBX_Helpers;
use FreePBX\modules\Googlecontacts\Account\AccountRepository;
use FreePBX\modules\Googlecontacts\Account\PdoAccountRepository;
use FreePBX\modules\Googlecontacts\Contact\ContactManagerGroup;
use FreePBX\modules\Googlecontacts\Contact\ContactSource;
use FreePBX\modules\Googlecontacts\Contact\SmsContactSource;
use FreePBX\modules\Googlecontacts\Google\PeopleContactSource;
use FreePBX\modules\Googlecontacts\Gui\ManagedContactNotice;
use FreePBX\modules\Googlecontacts\Google\PhotoDownloader;
use FreePBX\modules\Googlecontacts\Http\CurlHttpClient;
use FreePBX\modules\Googlecontacts\OAuth\Authorisation;
use FreePBX\modules\Googlecontacts\OAuth\GoogleOAuth;
use FreePBX\modules\Googlecontacts\OAuth\RedirectUri;
use FreePBX\modules\Googlecontacts\OAuth\SessionPendingStore;
use FreePBX\modules\Googlecontacts\Security\KeyFile;
use FreePBX\modules\Googlecontacts\Security\SecretBox;
use FreePBX\modules\Googlecontacts\Settings;
use FreePBX\modules\Googlecontacts\Storage\ModuleConfigStore;
use FreePBX\modules\Googlecontacts\SyncException;
use FreePBX\modules\Googlecontacts\Sync\FileLock;
use FreePBX\modules\Googlecontacts\Sync\PdoEntryMap;
use FreePBX\modules\Googlecontacts\Sync\PdoTransaction;
use FreePBX\modules\Googlecontacts\Sync\Synchroniser;
use FreePBX\modules\Googlecontacts\Sync\SyncService;
use InvalidArgumentException;

class Googlecontacts extends FreePBX_Helpers implements BMO
{
    private const JOB = 'sync';

    private const PAGE = 'config.php?display=googlecontacts';

    private const FLASH = 'googlecontacts_flash';

    public static function myGuiHooks()
    {
        return ['INTERCEPT' => 'modules/contactmanager/page.contactmanager.php'];
    }

    public function doGuiIntercept($filename, &$output)
    {
        $notice = new ManagedContactNotice(new PdoEntryMap($this->FreePBX->Database), $this->accounts());
        $output = $notice->render($_REQUEST) . $output;
    }

    public function install()
    {
        $this->scheduleSync();
    }

    public function uninstall()
    {
        $this->FreePBX->Job->removeAllByModule('googlecontacts');
    }

    public function backup()
    {
    }

    public function restore($backup)
    {
    }

    public function chownFreepbx()
    {
        return [['type' => 'file', 'path' => $this->keyPath(), 'perms' => 0600]];
    }

    public function settings(): Settings
    {
        return new Settings($this->store(), $this->secrets());
    }

    public function accounts(): AccountRepository
    {
        return new PdoAccountRepository($this->FreePBX->Database, $this->secrets());
    }

    public function syncService(): SyncService
    {
        $database = $this->FreePBX->Database;

        return new SyncService(
            $this->synchroniser(...),
            $this->accounts(),
            new PdoEntryMap($database),
            $this->group(),
            new PdoTransaction($database),
            new FileLock($this->FreePBX->Config->get('ASTRUNDIR') . '/googlecontacts.lock'),
            time(...),
        );
    }

    public function scheduleSync(): void
    {
        $job = $this->FreePBX->Job;
        $class = 'FreePBX\\modules\\Googlecontacts\\Job';
        $job->addClass('googlecontacts', self::JOB, $class, $this->settings()->schedule(), 600);
    }

    public function doConfigPageInit($page)
    {
        try {
            if ($_SERVER['REQUEST_METHOD'] === 'POST') {
                $this->handleAction($_POST);
            } elseif (isset($_GET['state'])) {
                $this->completeConnection($_GET);
            }
        } catch (SyncException | InvalidArgumentException $error) {
            $this->finish('danger', $error->getMessage());
        }
    }

    public function showPage(): string
    {
        $flash = $_SESSION[self::FLASH] ?? null;
        unset($_SESSION[self::FLASH]);
        try {
            $redirectUri = RedirectUri::fromServer($_SERVER);
            $redirectProblem = null;
        } catch (SyncException $error) {
            $redirectUri = null;
            $redirectProblem = $error->getMessage();
        }
        $settings = $this->settings();

        return load_view(__DIR__ . '/views/main.php', [
            'accounts' => $this->accounts()->all(),
            'groups' => $this->group()->available(),
            'clientId' => $settings->clientId(),
            'hasClientSecret' => $settings->hasClientSecret(),
            'domain' => $settings->domain(),
            'configured' => $settings->isConfigured(),
            'interval' => $settings->interval(),
            'smsOnMobile' => $settings->smsOnMobile(),
            'intervals' => array_keys(Settings::SCHEDULES),
            'redirectUri' => $redirectUri,
            'redirectProblem' => $redirectProblem,
            'flash' => $flash,
        ]);
    }

    private function handleAction(array $request): void
    {
        switch ($request['action'] ?? '') {
            case 'settings':
                $this->settings()->save(
                    (string) ($request['clientId'] ?? ''),
                    (string) ($request['clientSecret'] ?? ''),
                    (string) ($request['domain'] ?? ''),
                    (int) ($request['interval'] ?? 0),
                    isset($request['smsOnMobile']),
                );
                $this->scheduleSync();
                $this->finish('success', _('Settings saved.'));
            case 'connect':
                $this->redirect($this->authorisation()->begin(RedirectUri::fromServer($_SERVER)));
            case 'sync':
                $this->finishSync();
            case 'group':
                $this->syncService()->changeGroup((int) ($request['id'] ?? 0), (int) ($request['group'] ?? 0));
                $this->finishSync();
            case 'disconnect':
                $warning = $this->syncService()->disconnect(
                    (int) ($request['id'] ?? 0),
                    $this->oauth()->revoke(...),
                );
                $this->finish($warning === null ? 'success' : 'warning', $warning ?? _('Account disconnected.'));
        }
    }

    private function completeConnection(array $query): void
    {
        $grant = $this->authorisation()->complete($query);
        $this->accounts()->connect($grant->email, $grant->refreshToken);
        $this->finishSync();
    }

    private function finishSync(): never
    {
        set_time_limit(600);
        $lines = [];
        $failed = false;
        foreach ($this->syncService()->syncAll() as $email => $outcome) {
            $failed = $failed || is_string($outcome);
            $lines[] = is_string($outcome)
                ? "$email: $outcome"
                : sprintf(_('%s: %d added, %d updated, %d removed.'), $email, $outcome->added, $outcome->updated, $outcome->removed);
        }
        $this->finish($failed ? 'danger' : 'success', implode(' ', $lines) ?: _('No accounts are connected.'));
    }

    private function finish(string $type, string $message): never
    {
        $_SESSION[self::FLASH] = ['type' => $type, 'message' => $message];
        $this->redirect(self::PAGE);
    }

    private function redirect(string $location): never
    {
        header("Location: $location", true, 303);
        exit;
    }

    private function synchroniser(): Synchroniser
    {
        $database = $this->FreePBX->Database;

        return new Synchroniser(
            $this->contactSource(),
            new PhotoDownloader(new CurlHttpClient()),
            $this->group(),
            $this->accounts(),
            new PdoEntryMap($database),
            new PdoTransaction($database),
        );
    }

    private function contactSource(): ContactSource
    {
        $source = new PeopleContactSource($this->oauth(), new CurlHttpClient());

        return $this->settings()->smsOnMobile() ? new SmsContactSource($source) : $source;
    }

    private function authorisation(): Authorisation
    {
        return new Authorisation($this->oauth(), new SessionPendingStore(), random_bytes(...), $this->settings()->domain());
    }

    private function oauth(): GoogleOAuth
    {
        return new GoogleOAuth(new CurlHttpClient(), $this->settings()->credentials());
    }

    private function group(): ContactManagerGroup
    {
        return new ContactManagerGroup($this->FreePBX->Contactmanager);
    }

    private function store(): ModuleConfigStore
    {
        return new ModuleConfigStore($this);
    }

    private function secrets(): SecretBox
    {
        return new SecretBox(new KeyFile($this->keyPath()));
    }

    private function keyPath(): string
    {
        return $this->FreePBX->Config->get('ASTETCDIR') . '/googlecontacts.key';
    }
}
