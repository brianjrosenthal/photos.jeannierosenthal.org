<?php
declare(strict_types=1);

/** Builds the management objects with their shared database connection. */
class AppServices
{
    public static function activityLog(): ActivityLog
    {
        return new ActivityLog(Database::getConnection());
    }

    public static function selectionManagement(): SelectionManagement
    {
        return new SelectionManagement(Database::getConnection(), self::activityLog());
    }

    public static function mediaManagement(): MediaManagement
    {
        return new MediaManagement(Database::getConnection(), self::activityLog());
    }

    public static function userManagement(): UserManagement
    {
        return new UserManagement(Database::getConnection(), self::activityLog());
    }

    public static function rememberedLogin(): RememberedLogin
    {
        return new RememberedLogin(Database::getConnection(), self::activityLog());
    }

    /** The R2 bucket when it is configured, otherwise the local media folder (development). */
    public static function mediaStorage(): MediaStorage
    {
        $r2 = Config::get('r2', null);
        if (is_array($r2) && ($r2['access_key'] ?? '') !== '') {
            return new R2MediaStorage((string) ($r2['endpoint'] ?? ''), (string) ($r2['bucket'] ?? ''), (string) $r2['access_key'], (string) ($r2['secret_key'] ?? ''));
        }
        $directory = (string) Config::get('media_local_dir', '');
        if ($directory === '') {
            throw new RuntimeException("Uploads need 'r2' or 'media_local_dir' in config.local.php.");
        }
        return new LocalMediaStorage($directory);
    }

    public static function photoUploadService(): PhotoUploadService
    {
        return new PhotoUploadService(new PhotoUploadProcessor(), self::mediaStorage(), self::mediaManagement(), self::selectionManagement());
    }

    public static function selectionUIManager(): SelectionUIManager
    {
        return new SelectionUIManager(self::selectionManagement(), rtrim((string) Config::get('media_base_url', ''), '/'));
    }
}
