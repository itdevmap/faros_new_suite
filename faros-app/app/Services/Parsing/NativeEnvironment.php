<?php

namespace App\Services\Parsing;

final class NativeEnvironment
{
    public static function windows(): array
    {
        // PHP web SAPI exposes fewer OS variables in $_SERVER than CLI. Symfony filters
        // inherited environment against $_SERVER; native .NET still needs Windows roots.
        $env = [];
        foreach (['SystemRoot', 'WINDIR', 'SystemDrive', 'TEMP', 'TMP', 'USERPROFILE', 'LOCALAPPDATA', 'APPDATA', 'ProgramData', 'COMSPEC', 'PATH'] as $key) {
            $v = getenv($key);
            if (is_string($v) && $v !== '') {
                $env[$key] = $v;
            }
        }
        foreach (['APP_KEY', 'DB_PASSWORD', 'DB_USERNAME', 'FAROS_GMAIL_CLIENT_SECRET', 'FAROS_SETUP_ADMIN_PASSWORD'] as $key) {
            $env[$key] = false;
        }

        return $env;
    }
}
