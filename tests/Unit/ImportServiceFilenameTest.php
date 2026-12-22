<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Services\ImportService;
use Tests\TestCase;

class ImportServiceFilenameTest extends TestCase
{
    public function test_resolves_english_and_indonesian_month_filenames(): void
    {
        $service = new ImportService;

        $this->assertSame(
            'HRMSBY CV',
            $service->getSourceCodeFromFilename('DATA CUST PER 18 APR26 SBY CV(H04).xls')
        );
        $this->assertSame(
            'HRMDPS PC',
            $service->getSourceCodeFromFilename('DATA CUST PER 10 juni26 DPS PC(H04).xls')
        );
        $this->assertSame(
            'HRMSMG CV',
            $service->getSourceCodeFromFilename('DATA CUST PER 12 MRT26 SMG CV(H04).xls')
        );
        $this->assertSame(
            'HRMJKT CV',
            $service->getSourceCodeFromFilename('DATA CUST PER 10 mei 26 JKT CV(H04).xls')
        );
        $this->assertSame(
            'HRMDPS CV',
            $service->getSourceCodeFromFilename('DATA CUST PER 05 OKT26 DPS CV(H04).xls')
        );
    }
}
