<?php

use PHPUnit\Framework\TestCase;

final class ModuleXmlTest extends TestCase
{
    public function testKeyFilePermissionsHookIsRegistered(): void
    {
        $xml = simplexml_load_file(__DIR__ . '/../googlecontacts/module.xml');
        $method = $xml->hooks->framework->method;

        self::assertSame('chownFreepbx', (string) $method);
        self::assertSame('fwcChownFiles', (string) $method['callingMethod']);
        self::assertSame('Googlecontacts', (string) $method['class']);
    }
}
