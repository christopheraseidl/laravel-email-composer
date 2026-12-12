<?php

namespace CSeidl\EmailComposer\Actions\Recipients;

use CSeidl\EmailComposer\Exceptions\InvalidImport;
use CSeidl\EmailComposer\Models\Recipient;
use CSeidl\EmailComposer\Support\CsvReader;

/**
 * Routes a CSV's rows into parts, one JSON line per row.
 *
 * Rows go to a part by a hash of their email, so every row for one email
 * lands in the same part in file order: the last one still wins, and no two
 * parts race to create the same recipient.
 *
 * @internal
 */
class SplitImportFile
{
    /** Raw JSON per part; stays under SQS's 1 MiB once serialized and encrypted. */
    public const MAX_PART_BYTES = 256 * 1024;

    public function __construct(protected CsvReader $reader) {}

    /**
     * @return array<int, string> part number to its JSON lines
     *
     * @throws InvalidImport when the file has no email column
     */
    public function __invoke(string $localPath, int $rowsPerPart): array
    {
        $rows = $bytes = 0;

        foreach ($this->reader->rows($localPath, ['email']) as $line => $cells) {
            $rows++;
            $bytes += strlen(json_encode([$line, $cells], JSON_THROW_ON_ERROR)) + 1;
        }

        $parts = (int) max(
            ceil($rows / $rowsPerPart),
            ceil($bytes / self::MAX_PART_BYTES),
        );

        if ($parts === 0) {
            return [];
        }

        $handles = [];

        try {
            foreach (range(0, $parts - 1) as $part) {
                $handles[$part] = tmpfile() ?: throw new \RuntimeException('Cannot create a temporary file for the import.');
            }

            foreach ($this->reader->rows($localPath, ['email']) as $line => $cells) {
                $part = isset($cells['email'])
                    ? crc32(Recipient::normalizeEmail($cells['email'])) % $parts
                    : $line % $parts;

                fwrite($handles[$part], json_encode([$line, $cells], JSON_THROW_ON_ERROR)."\n");
            }

            return array_map(function ($handle) {
                rewind($handle);

                return (string) stream_get_contents($handle);
            }, $handles);
        } finally {
            array_map(fclose(...), $handles);
        }
    }
}
