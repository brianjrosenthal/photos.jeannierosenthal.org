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

    public static function selectionUIManager(): SelectionUIManager
    {
        return new SelectionUIManager(self::selectionManagement(), rtrim((string) Config::get('media_base_url', ''), '/'));
    }
}
