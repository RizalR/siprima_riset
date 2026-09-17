<?php
declare(strict_types=1);

const SIPRIMA_PASSWORD_HELP = 'Password minimal 8 karakter, mengandung huruf besar, huruf kecil, angka, dan simbol.';

function siprima_password_error(string $password): ?string
{
    // PASSWORD_DEFAULT currently uses bcrypt; reject silent truncation beyond 72 bytes.
    if (strlen($password) > 72 || str_contains($password, "\0")
        || preg_match('/^.{8,}$/us', $password) !== 1
        || !preg_match('/[A-Z]/', $password) || !preg_match('/[a-z]/', $password)
        || !preg_match('/[0-9]/', $password) || !preg_match('/[^a-zA-Z0-9\s]/u', $password)) {
        return SIPRIMA_PASSWORD_HELP;
    }
    $common = ['password1!', 'password123!', 'qwerty123!', 'admin123!', 'welcome1!', 'siprima123!'];
    if (in_array(strtolower($password), $common, true)) return 'Password terlalu umum. Pilih kombinasi lain.';
    return null;
}

function siprima_generate_password(int $length = 16): string
{
    $length = max(8, min(72, $length));
    $groups = ['ABCDEFGHJKLMNPQRSTUVWXYZ', 'abcdefghjkmnpqrstuvwxyz', '23456789', '!@#$%&*'];
    $chars = implode('', $groups);
    do {
        $password = '';
        foreach ($groups as $group) $password .= $group[random_int(0, strlen($group) - 1)];
        while (strlen($password) < $length) $password .= $chars[random_int(0, strlen($chars) - 1)];
        for ($i = strlen($password) - 1; $i > 0; $i--) {
            $j = random_int(0, $i);
            [$password[$i], $password[$j]] = [$password[$j], $password[$i]];
        }
    } while (siprima_password_error($password) !== null);
    return $password;
}
