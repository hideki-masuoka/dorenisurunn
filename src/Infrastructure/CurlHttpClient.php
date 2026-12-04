<?php

declare(strict_types=1);

namespace App\Infrastructure;

final class CurlHttpClient implements HttpClientInterface
{
    public function request(
        string $method,
        string $url,
        array $headers = [],
        ?string $body = null,
        int $timeoutSeconds = 5,
    ): ?array {
        $normalizedMethod = strtoupper($method);
        if ($normalizedMethod === '') {
            return null;
        }

        $ch = curl_init($url);
        if ($ch === false) {
            return null;
        }

        $formattedHeaders = [];
        foreach ($headers as $name => $value) {
            $formattedHeaders[] = $name . ': ' . $value;
        }

        $options = [
            CURLOPT_CUSTOMREQUEST => $normalizedMethod,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_FOLLOWLOCATION => true,
            CURLOPT_MAXREDIRS => 3,
            CURLOPT_TIMEOUT => $timeoutSeconds,
            CURLOPT_CONNECTTIMEOUT => min(3, $timeoutSeconds),
        ];

        if ($formattedHeaders !== []) {
            $options[CURLOPT_HTTPHEADER] = $formattedHeaders;
        }

        if ($body !== null) {
            $options[CURLOPT_POSTFIELDS] = $body;
        }

        curl_setopt_array($ch, $options);

        $responseBody = curl_exec($ch);
        if (!is_string($responseBody)) {
            error_log(sprintf('[CurlHttpClient] curl_exec failed: %s', curl_error($ch)));
            return null;
        }

        $status = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $contentType = curl_getinfo($ch, CURLINFO_CONTENT_TYPE);

        return [
            'status' => $status,
            'body' => $responseBody,
            'contentType' => is_string($contentType) && $contentType !== '' ? $contentType : null,
        ];
    }
}
