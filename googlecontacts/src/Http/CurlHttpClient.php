<?php

namespace FreePBX\modules\Googlecontacts\Http;

use FreePBX\modules\Googlecontacts\SyncException;

final class CurlHttpClient implements HttpClient
{
    public function get(string $url, array $headers = []): HttpResponse
    {
        $lines = [];
        foreach ($headers as $name => $value) {
            $lines[] = "$name: $value";
        }

        return $this->send($url, [CURLOPT_HTTPHEADER => $lines]);
    }

    public function post(string $url, array $fields): HttpResponse
    {
        return $this->send($url, [CURLOPT_POSTFIELDS => http_build_query($fields)]);
    }

    private function send(string $url, array $options): HttpResponse
    {
        $handle = curl_init($url);
        curl_setopt_array($handle, $options + [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_PROTOCOLS => CURLPROTO_HTTPS,
            CURLOPT_CONNECTTIMEOUT => 10,
            CURLOPT_TIMEOUT => 30,
        ]);
        $body = curl_exec($handle);
        if ($body === false) {
            throw new SyncException('Could not reach Google: ' . curl_error($handle));
        }

        return new HttpResponse(curl_getinfo($handle, CURLINFO_RESPONSE_CODE), $body);
    }
}
