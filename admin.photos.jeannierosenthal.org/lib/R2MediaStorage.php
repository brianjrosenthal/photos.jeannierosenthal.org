<?php
declare(strict_types=1);

/**
 * Stores media in the Cloudflare R2 bucket through its S3-compatible API
 * (a PUT signed with AWS Signature Version 4; no SDK needed).
 */
class R2MediaStorage implements MediaStorage
{
    private const REGION = 'auto';
    private const CACHE_CONTROL = 'public, max-age=31536000, immutable';

    public function __construct(
        private string $endpoint,
        private string $bucket,
        private string $accessKey,
        private string $secretKey,
    ) {
        if ($endpoint === '' || $bucket === '' || $accessKey === '' || $secretKey === '') {
            throw new RuntimeException("The 'r2' settings in config.local.php are incomplete.");
        }
    }

    public function storeFile(string $key, string $localPath, string $contentType, ?string $downloadFilename = null): void
    {
        $handle = fopen($localPath, 'rb');
        if ($handle === false) {
            throw new RuntimeException("Could not read $localPath");
        }
        $path = '/' . rawurlencode($this->bucket) . '/' . implode('/', array_map('rawurlencode', explode('/', $key)));
        $payloadHash = hash_file('sha256', $localPath);
        $headers = self::signedHeaders('PUT', (string) parse_url($this->endpoint, PHP_URL_HOST), $path, $payloadHash, gmdate('Ymd\THis\Z'), $this->accessKey, $this->secretKey);
        $headers['Content-Type'] = $contentType;
        $headers['Cache-Control'] = self::CACHE_CONTROL;
        if ($downloadFilename !== null) {
            $headers['Content-Disposition'] = 'attachment; filename="' . self::safeFilename($downloadFilename) . '"';
        }

        $curl = curl_init(rtrim($this->endpoint, '/') . $path);
        curl_setopt_array($curl, [
            CURLOPT_UPLOAD => true,
            CURLOPT_INFILE => $handle,
            CURLOPT_INFILESIZE => filesize($localPath),
            CURLOPT_HTTPHEADER => array_map(fn ($name, $value) => "$name: $value", array_keys($headers), $headers),
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_CONNECTTIMEOUT => 15,
            CURLOPT_TIMEOUT => 120,
        ]);
        $body = curl_exec($curl);
        $status = (int) curl_getinfo($curl, CURLINFO_RESPONSE_CODE);
        $error = curl_error($curl);
        fclose($handle);
        if ($body === false || $status < 200 || $status >= 300) {
            throw new RuntimeException("Storing $key failed (" . ($error !== '' ? $error : "HTTP $status") . ').');
        }
    }

    /**
     * The headers that authorize one S3 request (AWS Signature Version 4).
     *
     * @param string $amzDate e.g. "20261228T150000Z"
     * @return array<string,string>
     */
    public static function signedHeaders(string $method, string $host, string $path, string $payloadHash, string $amzDate, string $accessKey, string $secretKey): array
    {
        $date = substr($amzDate, 0, 8);
        $scope = "$date/" . self::REGION . '/s3/aws4_request';
        $signedHeaderNames = 'host;x-amz-content-sha256;x-amz-date';
        $canonicalRequest = implode("\n", [
            $method, $path, '',
            "host:$host", "x-amz-content-sha256:$payloadHash", "x-amz-date:$amzDate", '',
            $signedHeaderNames, $payloadHash,
        ]);
        $stringToSign = implode("\n", ['AWS4-HMAC-SHA256', $amzDate, $scope, hash('sha256', $canonicalRequest)]);
        $signingKey = hash_hmac('sha256', 'aws4_request',
            hash_hmac('sha256', 's3',
                hash_hmac('sha256', self::REGION,
                    hash_hmac('sha256', $date, 'AWS4' . $secretKey, true), true), true), true);
        return [
            'x-amz-content-sha256' => $payloadHash,
            'x-amz-date' => $amzDate,
            'Authorization' => "AWS4-HMAC-SHA256 Credential=$accessKey/$scope, SignedHeaders=$signedHeaderNames, Signature="
                . hash_hmac('sha256', $stringToSign, $signingKey),
        ];
    }

    /** A filename that is safe inside a quoted header value. */
    public static function safeFilename(string $name): string
    {
        $name = preg_replace('/[^A-Za-z0-9._ ()-]/', '_', basename($name)) ?? '';
        return $name === '' ? 'photo' : $name;
    }
}
