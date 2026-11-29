<?php
// Run as root on the production host. Secrets go directly to a root-only file.
$recipient = $argv[1] ?? '';
if (!filter_var($recipient, FILTER_VALIDATE_EMAIL)) { throw new RuntimeException('Valid alert recipient required.'); }
$config = require '/var/www/mydhiranbook/bootstrap/cache/config.php';
$smtp = $config['mail']['mailers']['smtp'];
$path = '/etc/mydhiranbook-operations.json';
$previous = is_file($path) ? json_decode(file_get_contents($path), true) : [];
$settings = [
    'recipient' => $recipient,
    'smtp' => [
        'host' => $smtp['host'], 'port' => $smtp['port'], 'scheme' => $smtp['scheme'] ?? null,
        'username' => $smtp['username'], 'password' => $smtp['password'], 'from' => $config['mail']['from']['address'],
    ],
    'state' => '/var/lib/mydhiranbook-operations', 'storage' => '/var/www/mydhiranbook/storage',
    'url' => 'https://mydhiranbook.shop',
    'services' => ['nginx', 'mydhiranbook-queue', 'mydhiranbook-php84@blue', 'mydhiranbook-php84@green'],
    'installed_at' => $previous['installed_at'] ?? time(),
    'backup_status' => '/var/lib/mydhiranbook-operations/backup.json',
    'backup_failure' => '/var/lib/mydhiranbook-operations/backup-failed',
];
umask(0077);
file_put_contents($path.'.tmp', json_encode($settings, JSON_THROW_ON_ERROR | JSON_PRETTY_PRINT));
chmod($path.'.tmp', 0600);
rename($path.'.tmp', $path);
echo 'Root-only monitoring configuration installed.'.PHP_EOL;
