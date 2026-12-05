<?php
/*
 * Print a password_hash() of the password in a file, for the disposable
 * stack's administrator. The password is never on a command line.
 *
 * Usage: php stack-password.php <password file>
 */

$password = trim((string) @file_get_contents($argv[1] ?? ''));

if ($password === '') {
	fwrite(STDERR, "usage: php stack-password.php <password file>\n");
	exit(2);
}

echo password_hash($password, PASSWORD_DEFAULT);
