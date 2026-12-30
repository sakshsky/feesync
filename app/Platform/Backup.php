<?php

namespace App\Platform;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use PDO;
use RuntimeException;
use Symfony\Component\Process\Process;

final class Backup
{
    private string $root;
    private string $privateRoot;

    public function __construct(private BackupArchive $archive)
    {
        $dir = (string) config('platform.backup_dir');
        $private = (string) config('filesystems.disks.local.root', storage_path('app/private'));
        if (!$dir || !$private || !is_dir($dir) || is_link($dir) || !is_writable($dir) || is_link($private)) {
            throw new RuntimeException('Use an existing, private, writable backup directory.');
        }
        $this->root = realpath($dir);
        $this->privateRoot = realpath($private) ?: $private;
        if ($this->contains($this->privateRoot, base_path())) {
            throw new RuntimeException('Use an isolated private file root.');
        }
        foreach ([base_path(), $this->privateRoot] as $source) {
            if ($this->contains($source, $this->root) || $this->contains($this->root, $source)) {
                throw new RuntimeException('Keep backups separate from application and private file directories.');
            }
        }
        if (DIRECTORY_SEPARATOR === '/' && (fileperms($this->root) & 0077)) {
            throw new RuntimeException('Set backup directory permissions to 0700.');
        }
    }

    private function contains(string $parent, string $candidate): bool
    {
        $clean = static fn ($p) => strtolower(rtrim(str_replace('\\', '/', $p), '/')).'/';
        return str_starts_with($clean($candidate), $clean($parent));
    }

    private function prepare(string $name): string
    {
        $path = $this->root.DIRECTORY_SEPARATOR.$name;
        if (!mkdir($path, 0700)) throw new RuntimeException('Cannot create private work directory.');
        return $path;
    }

    private function cleanup(string $path): void
    {
        if (is_dir($path) && !is_link($path) && dirname(realpath($path)) === $this->root
            && preg_match('/\A(?:stage|drill)-[0-9a-f]{24}\z/', basename($path))) {
            if (!File::deleteDirectory($path)) throw new RuntimeException('Remove failed drill staging data securely.');
        }
    }

    public function create(): string
    {
        $stage = $this->prepare('stage-'.bin2hex(random_bytes(12)));
        $file = 'feesync-'.gmdate('Ymd-His').'-'.bin2hex(random_bytes(8)).'.fsb';
        try {
            $database = $this->snapshot($stage);
            $this->archive->pack($stage.'/data.zip', $database, $this->privateRoot);
            $this->archive->seal($stage.'/data.zip', $stage.'/'.$file);
            if (!rename($stage.'/'.$file, $this->root.DIRECTORY_SEPARATOR.$file)) {
                throw new RuntimeException('Cannot publish finished archive.');
            }
            return $file;
        } finally {
            $this->cleanup($stage);
        }
    }

    private function snapshot(string $stage): string
    {
        $connection = DB::connection();
        if ($connection->getDriverName() === 'sqlite') {
            $db = $stage.'/database.sqlite';
            $pdo = $connection->getPdo();
            $pdo->exec('VACUUM INTO '.$pdo->quote($db));
            return $db;
        }
        $cfg = $connection->getConfig();
        if ($connection->getDriverName() !== 'mysql' || !preg_match('/\A[a-zA-Z0-9_]+\z/', $cfg['database'])) {
            throw new RuntimeException('Expected a MySQL database name containing letters, digits or underscores.');
        }
        $defaults = $stage.'/client.cnf';
        $options = ['user'=>$cfg['username'],'password'=>$cfg['password'],'host'=>$cfg['host'],'port'=>$cfg['port'] ?? 3306];
        if (!empty($cfg['unix_socket'])) $options['socket'] = $cfg['unix_socket'];
        $ini = "[client]\n";
        foreach ($options as $key => $value) {
            if (!is_scalar($value) || preg_match('/[\x00-\x1F]/', (string) $value)) {
                throw new RuntimeException('Unsupported database configuration.');
            }
            $ini .= $key.'="'.addcslashes((string) $value, "\\\"")."\"\n";
        }
        if (file_put_contents($defaults, $ini) !== strlen($ini)) throw new RuntimeException('Cannot stage client configuration.');
        chmod($defaults, 0600);
        $db = $stage.'/database.sql';
        try {
            $this->run([config('platform.dump'), '--defaults-file='.$defaults, '--single-transaction',
                '--quick', '--no-tablespaces', '--set-gtid-purged=OFF', '--skip-add-drop-table',
                '--hex-blob', '--result-file='.$db, $cfg['database']]);
            if (!is_file($db) || !filesize($db)) throw new RuntimeException('No snapshot produced.');
            return $db;
        } finally {
            unlink($defaults);
        }
    }

    private function run(array $argv, $input = null): string
    {
        $process = new Process($argv, null, ['MYSQL_PWD'=>false], $input, 1800);
        if ($process->run() !== 0) throw new RuntimeException('MySQL client failed. Check privileges, disk space and server access.');
        return trim($process->getOutput());
    }

    /** Restore only to a fresh drill directory and, for MySQL, a separately provisioned empty schema. */
    public function drill(string $file, ?string $target = null, ?string $client = null): string
    {
        if (!preg_match('/\Afeesync-\d{8}-\d{6}-[0-9a-f]{16}\.fsb\z/', $file)) {
            throw new RuntimeException('Use an archive basename from the configured directory.');
        }
        $source = $this->root.DIRECTORY_SEPARATOR.$file;
        if (!is_file($source) || is_link($source)) throw new RuntimeException('Backup file not available.');
        $stage = $this->prepare('drill-'.bin2hex(random_bytes(12)));
        $ok = false;
        try {
            $this->archive->unseal($source, $stage.'/data.zip');
            $db = $this->archive->unpack($stage.'/data.zip', $stage);
            unlink($stage.'/data.zip');
            if (basename($db) === 'database.sqlite') {
                $pdo = new PDO('sqlite:'.$db);
                $pdo->exec('PRAGMA query_only=ON');
                if ($pdo->query('PRAGMA integrity_check')->fetchColumn() !== 'ok') {
                    throw new RuntimeException('SQLite integrity check failed.');
                }
                $pdo->query('SELECT COUNT(*) FROM organizations')->fetchColumn();
                $pdo = null;
            } else {
                $this->restoreMySql($db, $target, $client);
                unlink($db);
            }
            $ok = true;
            return $stage;
        } finally {
            if (!$ok) $this->cleanup($stage);
        }
    }

    private function restoreMySql(string $db, ?string $target, ?string $client): void
    {
        $source = config('database.connections.'.config('database.default').'.database');
        if (!preg_match('/\Afs_restore_[a-z0-9_]{1,48}\z/', $target ?? '') || strcasecmp($source ?? '', $target) === 0) {
            throw new RuntimeException('Choose a dedicated fs_restore_ database.');
        }
        if (!$client || !is_file($client) || is_link($client) || $this->contains(base_path(), realpath($client))
            || (DIRECTORY_SEPARATOR === '/' && fileperms($client) & 0077)) {
            throw new RuntimeException('Supply a separate restricted MySQL defaults file outside the application.');
        }
        $cmd = [config('platform.mysql'), '--defaults-file='.realpath($client), '--batch',
            '--skip-column-names', '--local-infile=0', '--binary-mode', '--database='.$target];
        $count = $this->run([...$cmd, '--execute=SELECT COUNT(*) FROM information_schema.tables WHERE table_schema=DATABASE()']);
        if ($count !== '0') throw new RuntimeException('Refusing to restore into a nonempty database.');
        $input = fopen($db, 'rb');
        try {
            $this->run($cmd, $input);
        } finally {
            fclose($input);
        }
        $count = $this->run([...$cmd, '--execute=SELECT COUNT(*) FROM organizations']);
        if (!ctype_digit($count)) throw new RuntimeException('Missing restored organization data.');
    }
}
