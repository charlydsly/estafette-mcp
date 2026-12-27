<?php

declare(strict_types=1);

namespace Estafette;

/** Never truncate a working configuration or password on a failed write. */
final class PrivateFile
{
    public static function replace(string $path, string $contents): bool
    {
        if (is_link($path)) {
            $path = realpath($path);
            if ($path === false) {
                return false;
            }
        }
        if (file_exists($path) && (!is_file($path) || !is_writable($path))) {
            return false;
        }
        $tmp = dirname($path) . '/.estafette-' . bin2hex(random_bytes(16)) . '.tmp';
        $old = umask(0077);
        try {
            $file = @fopen($tmp, 'xb');
        } finally {
            umask($old);
        }
        if (!$file) {
            return false;
        }

        try {
            $ok = @fwrite($file, $contents) === strlen($contents) && @fflush($file);
            if (!fclose($file) || !$ok || !@rename($tmp, $path)) {
                return false;
            }
            clearstatcache(true, $path);

            return true;
        } finally {
            if (is_resource($file)) {
                fclose($file);
            }
            @unlink($tmp);
        }
    }

    /** Serialize read-modify-write operations across atomic replacements. */
    public static function locked(string $path, \Closure $work): bool
    {
        $lock = @fopen($path, 'c');
        if (!$lock) {
            return false;
        }
        try {
            if (!flock($lock, LOCK_EX)) {
                return false;
            }
            clearstatcache();

            return $work();
        } finally {
            fclose($lock);
        }
    }
}
