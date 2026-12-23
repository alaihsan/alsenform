<?php

namespace App\Support;

use Illuminate\Contracts\Foundation\Application;
use RuntimeException;

/**
 * The .env file, changed one value at a time: every other line and comment stays as it is.
 */
class EnvironmentFile
{
    public function __construct(protected Application $app) {}

    /**
     * Writes the given values in place of the ones there. A server without .env starts from
     * .env.example.
     *
     * @param  array<string, string>  $values
     */
    public function set(array $values): void
    {
        $path = $this->app->environmentFilePath();
        $source = is_file($path) ? $path : $this->app->basePath('.env.example');
        $content = is_file($source) ? (string) file_get_contents($source) : '';

        foreach ($values as $key => $value) {
            $line = $key.'='.$this->quote($value);
            $pattern = '/^'.preg_quote($key, '/').'=.*$/m';

            $content = preg_match($pattern, $content)
                ? (string) preg_replace_callback($pattern, fn (): string => $line, $content)
                : ltrim(rtrim($content, "\n")."\n{$line}\n", "\n");
        }

        $isNew = ! is_file($path);

        if (@file_put_contents($path, $content) === false) {
            throw new RuntimeException("Berkas {$path} tidak dapat ditulis. Beri izin tulis pada berkas itu, lalu coba lagi.");
        }

        if ($isNew) {
            @chmod($path, 0600);
        }
    }

    /**
     * A value as .env takes it: in quotes as soon as it holds more than letters, digits and the
     * signs that mean nothing there.
     */
    protected function quote(string $value): string
    {
        if (preg_match('/^[A-Za-z0-9_.:\/+=-]*$/', $value)) {
            return $value;
        }

        return '"'.addcslashes($value, '"\\$').'"';
    }
}
