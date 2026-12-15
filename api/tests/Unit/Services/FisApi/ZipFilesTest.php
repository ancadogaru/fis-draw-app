<?php

namespace Tests\Unit\Services\FisApi;

use App\Services\FisApi\ZipFiles;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use UnexpectedValueException;

#[CoversClass(ZipFiles::class)]
class ZipFilesTest extends TestCase
{
    public function test_reads_deflated_and_stored_files(): void
    {
        $files = ZipFiles::read((string) file_get_contents(__DIR__.'/../../../fixtures/fis-points-list-AL.zip'));

        $this->assertSame(['AL2227hdr.csv', 'AL2227com.csv', 'AL2227pts.csv', 'AL2227cat.csv'], array_keys($files));
        $this->assertStringStartsWith("Listid\tSeasoncode", $files['AL2227hdr.csv']);
        $this->assertSame("Recid\tListid\r\n", $files['AL2227cat.csv']);
    }

    public function test_refuses_bytes_that_are_not_a_zip_archive(): void
    {
        $this->expectException(UnexpectedValueException::class);
        ZipFiles::read('{"message":"Unauthenticated."}');
    }

    public function test_refuses_a_truncated_archive(): void
    {
        $archive = (string) file_get_contents(__DIR__.'/../../../fixtures/fis-points-list-AL.zip');

        $this->expectException(UnexpectedValueException::class);
        ZipFiles::read(substr($archive, 200));
    }
}
