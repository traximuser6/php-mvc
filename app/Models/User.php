<?php

declare(strict_types=1);

namespace App\Models;

/**
 * WHY: Concrete model showing active-record on top of QueryBuilder.
 * Passwords are stored with password_hash(); verify with password_verify().
 */
final class User extends Model
{
    protected string $table = 'users';
    protected string $primaryKey = 'id';

    public static function findByEmail(string $email, ?\Core\Database\Connection $connection = null): ?array
    {
        return static::query($connection)->where('email', '=', $email)->first();
    }

    public static function verifyCredentials(string $email, string $password, ?\Core\Database\Connection $connection = null): ?array
    {
        $user = self::findByEmail($email, $connection);
        if ($user === null) {
            return null;
        }
        if (! password_verify($password, (string) $user['password'])) {
            return null;
        }
        return $user;
    }

    /** Hash a password for storage. */
    public static function hashPassword(string $plain): string
    {
        return password_hash($plain, PASSWORD_DEFAULT);
    }
}
