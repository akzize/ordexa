<?php

namespace App\Modules\Operations\Backup;

use Generator;
use RuntimeException;

/**
 * Chunked authenticated encryption (libsodium secretstream, XChaCha20-Poly1305).
 *
 * File layout: MAGIC, 24-byte stream header, then frames of [uint32 length][ciphertext].
 * Every frame is authenticated and the last one carries TAG_FINAL, so tampering,
 * reordering and truncation are all detected. Memory use is bounded by CHUNK_BYTES.
 */
final class EncryptedStream
{
    public const MAGIC = "ORDXBK1\n";

    private const CHUNK_BYTES = 65536;

    /** @var resource */
    private $handle;

    private string $state;

    private string $buffer = '';

    private function __construct(string $path, private readonly string $key)
    {
        $handle = fopen($path, 'xb');

        if ($handle === false) {
            throw new RuntimeException("Cannot create backup file [{$path}].");
        }

        $this->handle = $handle;
        [$this->state, $header] = sodium_crypto_secretstream_xchacha20poly1305_init_push($this->key);
        $this->writeRaw(self::MAGIC.$header);
    }

    public static function create(string $path, string $key): self
    {
        return new self($path, self::validKey($key));
    }

    public function write(string $plaintext): void
    {
        $this->buffer .= $plaintext;

        while (strlen($this->buffer) >= self::CHUNK_BYTES) {
            $this->pushFrame(substr($this->buffer, 0, self::CHUNK_BYTES), SODIUM_CRYPTO_SECRETSTREAM_XCHACHA20POLY1305_TAG_MESSAGE);
            $this->buffer = substr($this->buffer, self::CHUNK_BYTES);
        }
    }

    public function close(): void
    {
        $this->pushFrame($this->buffer, SODIUM_CRYPTO_SECRETSTREAM_XCHACHA20POLY1305_TAG_FINAL);
        $this->buffer = '';
        fclose($this->handle);
    }

    /**
     * Decrypts a backup file, yielding plaintext chunks in order.
     *
     * @return Generator<int, string>
     */
    public static function read(string $path, string $key): Generator
    {
        $key = self::validKey($key);
        $handle = fopen($path, 'rb');

        if ($handle === false) {
            throw new RuntimeException("Cannot open backup file [{$path}].");
        }

        try {
            if (fread($handle, strlen(self::MAGIC)) !== self::MAGIC) {
                throw new RuntimeException('Not an Ordexa backup file.');
            }

            $header = fread($handle, SODIUM_CRYPTO_SECRETSTREAM_XCHACHA20POLY1305_HEADERBYTES);
            $state = sodium_crypto_secretstream_xchacha20poly1305_init_pull((string) $header, $key);

            while (true) {
                $length = fread($handle, 4);

                if ($length === false || strlen($length) !== 4) {
                    throw new RuntimeException('Backup file is truncated.');
                }

                $size = unpack('N', $length);
                $frameLength = is_array($size) ? (int) $size[1] : 0;

                // Bounded so a corrupt length can't force a huge allocation.
                if ($frameLength < SODIUM_CRYPTO_SECRETSTREAM_XCHACHA20POLY1305_ABYTES
                    || $frameLength > self::CHUNK_BYTES + SODIUM_CRYPTO_SECRETSTREAM_XCHACHA20POLY1305_ABYTES) {
                    throw new RuntimeException('Backup file is corrupt.');
                }

                $frame = fread($handle, $frameLength);
                $result = sodium_crypto_secretstream_xchacha20poly1305_pull($state, (string) $frame);

                if ($result === false) {
                    throw new RuntimeException('Backup file failed authentication (wrong key or modified file).');
                }

                [$plaintext, $tag] = $result;

                yield $plaintext;

                if ($tag === SODIUM_CRYPTO_SECRETSTREAM_XCHACHA20POLY1305_TAG_FINAL) {
                    return;
                }
            }
        } finally {
            fclose($handle);
        }
    }

    private function pushFrame(string $plaintext, int $tag): void
    {
        $frame = sodium_crypto_secretstream_xchacha20poly1305_push($this->state, $plaintext, '', $tag);
        $this->writeRaw(pack('N', strlen($frame)).$frame);
    }

    private function writeRaw(string $bytes): void
    {
        if (fwrite($this->handle, $bytes) !== strlen($bytes)) {
            throw new RuntimeException('Failed to write backup file.');
        }
    }

    private static function validKey(string $encoded): string
    {
        $key = base64_decode($encoded, true);

        if ($key === false || strlen($key) !== SODIUM_CRYPTO_SECRETSTREAM_XCHACHA20POLY1305_KEYBYTES) {
            throw new RuntimeException('BACKUP_KEY must be a base64-encoded 32-byte key.');
        }

        return $key;
    }
}
