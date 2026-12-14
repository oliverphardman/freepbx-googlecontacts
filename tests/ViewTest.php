<?php

use FreePBX\modules\Googlecontacts\Account\Account;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class ViewTest extends TestCase
{
    public static function connectStates(): array
    {
        return [
            'ready' => [true, 'https://pbx.example.com/admin/config.php', false],
            'no Google settings' => [false, 'https://pbx.example.com/admin/config.php', true],
            'unusable address' => [true, null, true],
        ];
    }

    #[DataProvider('connectStates')]
    public function testConnectButton(bool $configured, ?string $redirectUri, bool $disabled): void
    {
        $html = $this->render(['configured' => $configured, 'redirectUri' => $redirectUri]);

        preg_match('/<button[^>]*value="connect"[^>]*>/', $html, $button);
        self::assertSame($disabled, str_contains($button[0], ' disabled'));
        self::assertStringContainsString('href="https://console.cloud.google.com/auth"', $html);
    }

    public function testIntervalLabels(): void
    {
        $html = $this->render(['configured' => true, 'redirectUri' => null, 'intervals' => [15, 60, 360]]);

        preg_match_all('/<option value="\d+"[^>]*>([^<]+ (?:minutes|hours?))<\/option>/', $html, $labels);
        self::assertSame(['15 minutes', '1 hour', '6 hours'], $labels[1]);
    }

    public function testAccountShowsItsGroupAsSelected(): void
    {
        $html = $this->render([
            'configured' => true,
            'redirectUri' => null,
            'accounts' => [new Account(1, 'ada@example.com', 3, false, null, null)],
            'groups' => [3 => 'Suppliers <b>'],
        ]);

        self::assertStringContainsString('<option value="3" selected>Suppliers &lt;b&gt;</option>', $html);
    }

    private function render(array $variables): string
    {
        extract($variables + [
            'accounts' => [],
            'groups' => [],
            'clientId' => '',
            'hasClientSecret' => false,
            'domain' => '',
            'interval' => 60,
            'smsOnMobile' => true,
            'intervals' => [60],
            'redirectProblem' => null,
            'flash' => null,
        ]);
        ob_start();
        require __DIR__ . '/../googlecontacts/views/main.php';

        return ob_get_clean();
    }
}
