<?php

use FreePBX\modules\Googlecontacts\Google\PhotoDownloader;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class PhotoDownloaderTest extends TestCase
{
    private const GIF = 'R0lGODlhAQABAIAAAAAAAP///yH5BAEAAAAALAAAAAABAAEAAAIBRAA7';

    public function testDownloadsAnImage(): void
    {
        $http = (new FakeHttp())->willRaw(200, base64_decode(self::GIF));

        self::assertSame(base64_decode(self::GIF), (new PhotoDownloader($http))->fetch('https://lh3.googleusercontent.com/a'));
    }

    public static function unusableResponses(): array
    {
        return [[404, base64_decode(self::GIF)], [200, '<html>not an image</html>']];
    }

    #[DataProvider('unusableResponses')]
    public function testRejectsUnusableResponses(int $status, string $body): void
    {
        $http = (new FakeHttp())->willRaw($status, $body);

        self::assertNull((new PhotoDownloader($http))->fetch('https://lh3.googleusercontent.com/a'));
    }

    public function testOnlyContactsGoogleImageHosts(): void
    {
        $http = new FakeHttp();

        self::assertNull((new PhotoDownloader($http))->fetch('https://evil.example/googleusercontent.com'));
        self::assertSame([], $http->requests);
    }
}
