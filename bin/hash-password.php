<?php

declare(strict_types=1);

// Prints a PASSWORD_HASH line for .env.

$isTerminal = stream_isatty(STDIN);
if ($isTerminal) {
    fwrite(STDERR, 'Password (typing is hidden): ');
    shell_exec('stty -echo');
}
$password = rtrim((string) fgets(STDIN), "\r\n");
if ($isTerminal) {
    shell_exec('stty echo');
    fwrite(STDERR, "\n");
}

if ($password === '') {
    fwrite(STDERR, "The password can't be empty.\n");
    exit(1);
}
echo "PASSWORD_HASH='" . password_hash($password, PASSWORD_DEFAULT) . "'\n";
