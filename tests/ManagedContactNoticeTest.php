<?php

use FreePBX\modules\Googlecontacts\Account\PdoAccountRepository;
use FreePBX\modules\Googlecontacts\Gui\ManagedContactNotice;
use FreePBX\modules\Googlecontacts\Sync\PdoEntryMap;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class ManagedContactNoticeTest extends TestCase
{
    private ManagedContactNotice $notice;

    protected function setUp(): void
    {
        $database = database();
        $accounts = new PdoAccountRepository($database, secretBox());
        $entries = new PdoEntryMap($database);
        $entries->save($accounts->connect('<ada>@example.com', 'token')->id, 'people/1', 7, 'hash');
        $this->notice = new ManagedContactNotice($entries, $accounts);
    }

    public function testWarnsOnASyncedContact(): void
    {
        $html = $this->notice->render(['action' => 'showentry', 'entry' => '7']);

        self::assertStringContainsString('managed by Google (&lt;ada&gt;@example.com)', $html);
    }

    public static function otherPages(): array
    {
        return [
            'manual contact' => [['action' => 'showentry', 'entry' => '8']],
            'group listing' => [['action' => 'showgroup', 'entry' => '7']],
            'no contact' => [['action' => 'showentry']],
        ];
    }

    #[DataProvider('otherPages')]
    public function testIsSilentElsewhere(array $request): void
    {
        self::assertSame('', $this->notice->render($request));
    }
}
