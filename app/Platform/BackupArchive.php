<?php

namespace App\Platform;

use RuntimeException;
use ZipArchive;

/** Version 1 archives are ZIPs sealed with libsodium's authenticated stream format. */
final class BackupArchive
{
    private const MAGIC = 'FSB1';
    private const FRAME = 65536;
    private string $key;

    public function __construct()
    {
        if (!extension_loaded('sodium') || !class_exists(ZipArchive::class)) {
            throw new RuntimeException('Enable the PHP sodium and zip extensions for the backup commands.');
        }
        $key = base64_decode((string) config('platform.backup_key'), true);
        if ($key === false || strlen($key) !== SODIUM_CRYPTO_SECRETSTREAM_XCHACHA20POLY1305_KEYBYTES) {
            throw new RuntimeException('Configure a dedicated 32-byte base64 backup key.');
        }
        $this->key = $key;
    }

    public function seal(string $source, string $destination): void
    {
        $input = fopen($source, 'rb');
        $output = fopen($destination, 'xb');
        try {
            [$state, $header] = sodium_crypto_secretstream_xchacha20poly1305_init_push($this->key);
            $this->write($output, self::MAGIC.$header);
            do {
                $plain = fread($input, self::FRAME);
                if ($plain === false) throw new RuntimeException('Cannot read staged archive.');
                $last = feof($input);
                $tag = $last ? SODIUM_CRYPTO_SECRETSTREAM_XCHACHA20POLY1305_TAG_FINAL
                    : SODIUM_CRYPTO_SECRETSTREAM_XCHACHA20POLY1305_TAG_MESSAGE;
                $this->write($output, sodium_crypto_secretstream_xchacha20poly1305_push($state, $plain, self::MAGIC, $tag));
            } while (!$last);
            if (!fflush($output)) throw new RuntimeException('Cannot flush backup file.');
        } finally {
            fclose($input);
            fclose($output);
        }
    }

    public function unseal(string $source, string $destination): void
    {
        $input = fopen($source, 'rb');
        $output = fopen($destination, 'xb');
        try {
            if (fread($input, 4) !== self::MAGIC) throw new RuntimeException('Unknown archive version.');
            $header = fread($input, SODIUM_CRYPTO_SECRETSTREAM_XCHACHA20POLY1305_HEADERBYTES);
            if (strlen($header) !== SODIUM_CRYPTO_SECRETSTREAM_XCHACHA20POLY1305_HEADERBYTES) {
                throw new RuntimeException('Truncated backup header.');
            }
            $state = sodium_crypto_secretstream_xchacha20poly1305_init_pull($header, $this->key);
            while (!feof($input)) {
                $block = fread($input, self::FRAME + SODIUM_CRYPTO_SECRETSTREAM_XCHACHA20POLY1305_ABYTES);
                if (!$block) break;
                $decoded = sodium_crypto_secretstream_xchacha20poly1305_pull($state, $block, self::MAGIC);
                if ($decoded === false) throw new RuntimeException('Archive authentication failed.');
                [$plain, $tag] = $decoded;
                $this->write($output, $plain);
                if ($tag === SODIUM_CRYPTO_SECRETSTREAM_XCHACHA20POLY1305_TAG_FINAL) {
                    if (fread($input, 1) !== '') throw new RuntimeException('Unexpected bytes after archive end.');
                    if (!fflush($output)) throw new RuntimeException('Cannot flush restored archive.');
                    return;
                }
            }
            throw new RuntimeException('Truncated backup.');
        } finally {
            fclose($input);
            fclose($output);
        }
    }

    private function write($stream, string $bytes): void
    {
        if (fwrite($stream, $bytes) !== strlen($bytes)) throw new RuntimeException('Incomplete backup write.');
    }

    private function validate(string $path): void
    {
        if (!in_array($path, ['database.sql','database.sqlite'], true) && !str_starts_with($path, 'private/')) {
            throw new RuntimeException('Unexpected archive entry.');
        }
        foreach (explode('/', $path) as $segment) {
            if ($segment === '' || preg_match('~[\\\\:\x00-\x1f]|[. ]$~D', $segment)
                || preg_match('/^(?:CON|PRN|AUX|NUL|COM[0-9]|LPT[0-9])(?:\.|$)/i', $segment)) {
                throw new RuntimeException('Unsafe archive entry name.');
            }
        }
    }

    public function pack(string $file, string $database, string $privateRoot): void
    {
        $zip = new ZipArchive();
        if ($zip->open($file, ZipArchive::CREATE | ZipArchive::EXCL) !== true) throw new RuntimeException('Cannot create archive.');
        try {
            if (!$zip->addFile($database, basename($database))) throw new RuntimeException('Cannot stage database.');
            if (is_dir($privateRoot)) {
                $files = new \RecursiveIteratorIterator(
                    new \RecursiveDirectoryIterator($privateRoot, \FilesystemIterator::SKIP_DOTS),
                    \RecursiveIteratorIterator::SELF_FIRST
                );
                foreach ($files as $item) {
                    if ($item->isLink()) throw new RuntimeException('Private file tree contains a symlink.');
                    if ($item->isDir()) continue;
                    $relative = substr($item->getPathname(), strlen($privateRoot) + 1);
                    $name = 'private/'.str_replace(DIRECTORY_SEPARATOR, '/', $relative);
                    $this->validate($name);
                    if (!$item->isFile() || !$zip->addFile($item->getPathname(), $name)) {
                        throw new RuntimeException('Unable to archive private file.');
                    }
                }
            }
        } finally {
            if (!$zip->close()) throw new RuntimeException('Cannot finish archive.');
        }
    }

    public function unpack(string $file, string $dir): string
    {
        $zip = new ZipArchive();
        if ($zip->open($file, ZipArchive::CHECKCONS) !== true) throw new RuntimeException('Invalid backup archive.');
        $database = null;
        try {
            for ($i = 0; $i < $zip->numFiles; $i++) {
                $name = $zip->getNameIndex($i);
                $this->validate($name);
                $path = $dir.DIRECTORY_SEPARATOR.str_replace('/', DIRECTORY_SEPARATOR, $name);
                if (str_starts_with($name, 'database.')) {
                    if ($database !== null) throw new RuntimeException('Multiple database snapshots found.');
                    $database = $path;
                }
                if (!is_dir(dirname($path)) && !mkdir(dirname($path), 0700, true)) throw new RuntimeException('Cannot create drill directory.');
                $in = $zip->getStreamIndex($i);
                $out = fopen($path, 'xb');
                try {
                    if (stream_copy_to_stream($in, $out) !== $zip->statIndex($i)['size'] || !fflush($out)) {
                        throw new RuntimeException('Incomplete drill file.');
                    }
                } finally {
                    fclose($out);
                    fclose($in);
                }
            }
        } finally {
            $zip->close();
        }
        return $database ?? throw new RuntimeException('Archive contains no database.');
    }
}
