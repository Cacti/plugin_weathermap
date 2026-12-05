<?php
/*
 * Write include/config.php for the disposable stack from config.php.dist.
 * The database password is read from a file, never taken from the command line.
 *
 * Usage: php stack-config.php <cacti dir> <database host> <database name> <password file>
 */

[, $dir, $host, $name, $secret] = $argv + array_fill(0, 5, '');

$password = trim((string) @file_get_contents($secret));

if ($dir === '' || $host === '' || $name === '' || $password === '') {
	fwrite(STDERR, "usage: php stack-config.php <cacti dir> <host> <database> <password file>\n");
	exit(2);
}

$config = (string) file_get_contents("$dir/include/config.php.dist");
$values = [
	'database_default'  => $name,
	'database_hostname' => $host,
	'database_username' => 'cactiuser',
	'database_password' => $password,
];

foreach ($values as $variable => $value) {
	$config = preg_replace(
		'/^\$' . $variable . '\s*=\s*\'[^\']*\';/m',
		'$' . $variable . " = '" . addslashes($value) . "';",
		$config,
		1,
		$count
	);

	if ($count !== 1) {
		fwrite(STDERR, "config.php.dist has no \$$variable line\n");
		exit(1);
	}
}

file_put_contents("$dir/include/config.php", $config);
chmod("$dir/include/config.php", 0600);
