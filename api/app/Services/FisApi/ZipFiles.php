<?php

namespace App\Services\FisApi;

use UnexpectedValueException;

/**
 * Reads the files of a ZIP archive held in memory, without the zip extension
 * (the app image does not install it). Supports what the FIS data feeds use:
 * stored and deflated files, found through the central directory.
 */
final class ZipFiles
{
    private const END_OF_CENTRAL_DIRECTORY = 0x06054B50;

    private const CENTRAL_DIRECTORY_ENTRY = 0x02014B50;

    private const LOCAL_FILE_HEADER = 0x04034B50;

    private const END_RECORD_SIZE = 22;

    private const MAX_COMMENT_SIZE = 0xFFFF;

    private const METHOD_STORED = 0;

    private const METHOD_DEFLATED = 8;

    /**
     * @return array<string, string> file name => contents
     *
     * @throws UnexpectedValueException when the bytes are not a ZIP archive this reader supports
     */
    public static function read(string $archive): array
    {
        $end = self::endRecordOffset($archive);
        $entryCount = self::uint16($archive, $end + 10);
        $offset = self::uint32($archive, $end + 16);

        $files = [];
        for ($index = 0; $index < $entryCount; $index++) {
            if (self::uint32($archive, $offset) !== self::CENTRAL_DIRECTORY_ENTRY) {
                throw new UnexpectedValueException('Broken ZIP central directory.');
            }
            $method = self::uint16($archive, $offset + 10);
            $compressedSize = self::uint32($archive, $offset + 20);
            $nameLength = self::uint16($archive, $offset + 28);
            $extraLength = self::uint16($archive, $offset + 30);
            $commentLength = self::uint16($archive, $offset + 32);
            $localHeader = self::uint32($archive, $offset + 42);
            $name = substr($archive, $offset + 46, $nameLength);

            $files[$name] = self::contents($archive, $localHeader, $method, $compressedSize);
            $offset += 46 + $nameLength + $extraLength + $commentLength;
        }

        return $files;
    }

    private static function endRecordOffset(string $archive): int
    {
        $searchFrom = max(0, strlen($archive) - self::END_RECORD_SIZE - self::MAX_COMMENT_SIZE);
        $position = strrpos($archive, pack('V', self::END_OF_CENTRAL_DIRECTORY), $searchFrom);
        if ($position === false) {
            throw new UnexpectedValueException('Not a ZIP archive.');
        }

        return $position;
    }

    private static function contents(string $archive, int $localHeader, int $method, int $compressedSize): string
    {
        if (self::uint32($archive, $localHeader) !== self::LOCAL_FILE_HEADER) {
            throw new UnexpectedValueException('Broken ZIP file header.');
        }
        $start = $localHeader + 30 + self::uint16($archive, $localHeader + 26) + self::uint16($archive, $localHeader + 28);
        $data = substr($archive, $start, $compressedSize);

        $contents = match ($method) {
            self::METHOD_STORED => $data,
            self::METHOD_DEFLATED => @gzinflate($data),
            default => throw new UnexpectedValueException("Unsupported ZIP compression method $method."),
        };
        if ($contents === false) {
            throw new UnexpectedValueException('A file in the ZIP archive cannot be decompressed.');
        }

        return $contents;
    }

    private static function uint16(string $archive, int $offset): int
    {
        return self::unpack('v', $archive, $offset, 2);
    }

    private static function uint32(string $archive, int $offset): int
    {
        return self::unpack('V', $archive, $offset, 4);
    }

    private static function unpack(string $format, string $archive, int $offset, int $length): int
    {
        if ($offset < 0 || $offset + $length > strlen($archive)) {
            throw new UnexpectedValueException('Truncated ZIP archive.');
        }

        return unpack($format, $archive, $offset)[1];
    }
}
