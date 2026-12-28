<?php
declare(strict_types=1);

class UserManagementTest
{
    public function testRejectsShortPasswords(): void
    {
        assert_throws(InvalidArgumentException::class, fn () => UserManagement::assertPasswordIsStrong('short1!'));
    }

    public function testRejectsLettersOnlyPasswords(): void
    {
        assert_throws(InvalidArgumentException::class, fn () => UserManagement::assertPasswordIsStrong('onlylettershere'));
    }

    public function testAcceptsLongMixedPasswords(): void
    {
        UserManagement::assertPasswordIsStrong('correct-horse-42');
    }
}
