<?php
declare(strict_types=1);

/** Remembers what was stored instead of sending it anywhere. */
class RecordingMediaStorage implements MediaStorage
{
    public array $stored = [];

    public function storeFile(string $key, string $localPath, string $contentType, ?string $downloadFilename = null): void
    {
        $this->stored[$key] = ['type' => $contentType, 'bytes' => filesize($localPath), 'download' => $downloadFilename];
    }
}

class PhotoUploadTest
{
    public function testFitWithinKeepsTheShapeAndNeverEnlarges(): void
    {
        assert_same([2560, 1920], PhotoUploadProcessor::fitWithin(4032, 3024, 2560));
        assert_same([450, 600], PhotoUploadProcessor::fitWithin(3024, 4032, 600));
        assert_same([800, 600], PhotoUploadProcessor::fitWithin(800, 600, 2560));
    }

    public function testParsesTheCameraDate(): void
    {
        assert_same('2026-07-04 15:21:00', PhotoUploadProcessor::parseExifDate('2026:07:04 15:21:00'));
        assert_same(null, PhotoUploadProcessor::parseExifDate('0000:00:00 00:00:00'));
        assert_same(null, PhotoUploadProcessor::parseExifDate(null));
    }

    public function testDateFromTheForm(): void
    {
        assert_same('2026-07-04 12:00:00', PhotoUploadService::dateFromForm('2026-07-04'));
        assert_same(null, PhotoUploadService::dateFromForm('2026-02-30'));
        assert_same(null, PhotoUploadService::dateFromForm(''));
    }

    public function testNewUuidLooksLikeAPhotosIdentifier(): void
    {
        assert_same(1, preg_match('/^[0-9A-F]{8}-[0-9A-F]{4}-4[0-9A-F]{3}-[89AB][0-9A-F]{3}-[0-9A-F]{12}$/', PhotoUploadService::newUuid()));
    }

    public function testProcessMakesUprightWebAndThumbnailCopies(): void
    {
        $directory = sys_get_temp_dir() . '/photo-upload-test-' . bin2hex(random_bytes(4));
        mkdir($directory);
        $source = "$directory/source.png";
        imagepng(imagecreatetruecolor(3000, 1500), $source);
        try {
            $result = (new PhotoUploadProcessor())->process($source, $directory);
            assert_same([2560, 1280, 'png', 'image/png', null], [$result['width'], $result['height'], $result['extension'], $result['contentType'], $result['takenAt']]);
            assert_same([600, 300], array_slice(getimagesize($result['thumbnailPath']), 0, 2));
            assert_same(IMAGETYPE_JPEG, getimagesize($result['webPath'])[2]);
        } finally {
            array_map('unlink', glob("$directory/*"));
            rmdir($directory);
        }
    }

    public function testProcessRejectsFilesThatAreNotPictures(): void
    {
        $file = tempnam(sys_get_temp_dir(), 'not-a-picture');
        file_put_contents($file, 'hello');
        try {
            assert_throws(InvalidArgumentException::class, fn () => (new PhotoUploadProcessor())->process($file, sys_get_temp_dir()));
        } finally {
            unlink($file);
        }
    }

    public function testSignsRequestsTheSameWayEveryTime(): void
    {
        $headers = R2MediaStorage::signedHeaders('PUT', 'example.r2.cloudflarestorage.com', '/bucket/2026/web/A.jpg', str_repeat('a', 64), '20261228T150000Z', 'KEY', 'SECRET');
        assert_same('20261228T150000Z', $headers['x-amz-date']);
        assert_same(1, preg_match('#^AWS4-HMAC-SHA256 Credential=KEY/20261228/auto/s3/aws4_request, SignedHeaders=host;x-amz-content-sha256;x-amz-date, Signature=[0-9a-f]{64}$#', $headers['Authorization']));
        $other = R2MediaStorage::signedHeaders('PUT', 'example.r2.cloudflarestorage.com', '/bucket/2026/web/B.jpg', str_repeat('a', 64), '20261228T150000Z', 'KEY', 'SECRET');
        assert_same(false, $headers['Authorization'] === $other['Authorization']);
    }

    public function testDownloadFilenamesAreMadeSafe(): void
    {
        assert_same('beach_ day (1).jpg', R2MediaStorage::safeFilename("../beach\" day (1).jpg"));
        assert_same('photo', R2MediaStorage::safeFilename(''));
    }
}
