<?php

namespace Tests\Unit;

use App\Controllers\ImageController;
use PHPUnit\Framework\TestCase;

/**
 * Reihenfolge der Tags in der Auswahl im Formular (GET /image/{image}/tags).
 */
class ImageTagSortTest extends TestCase
{
    public function testSortsLatestVersionsNamedTagsAndHashes(): void
    {
        $this->assertSame(
            [
                'latest',
                'v2.0.0-alpine3.19',
                '1.10.0',
                '1.9.0',
                '1.2.3',
                '1.2.3-alpine',
                'v1.2.3',
                'edge',
                'main',
                'sha256-0a1b2c3d4e5f.sig',
                'sha256-9f86d081884c.att',
            ],
            ImageController::sortTags([
                'sha256-9f86d081884c.att',
                '1.2.3-alpine',
                'main',
                '1.9.0',
                'latest',
                'v1.2.3',
                'sha256-0a1b2c3d4e5f.sig',
                '1.10.0',
                'edge',
                'v2.0.0-alpine3.19',
                '1.2.3',
            ])
        );
    }

    public function testDateTagsComeAfterVersions(): void
    {
        // So bei alpine: Datums-Tags sind Stände von edge, keine Versionen über 3.24 (Kalenderversionen mit Punkt bleiben Versionen)
        $this->assertSame(
            ['latest', '2024.10', '3.24', '3.23.4', '20261128', '20261015', '20250101-amd64', 'edge'],
            ImageController::sortTags(['20261015', '3.23.4', 'edge', '20261128', 'latest', '20250101-amd64', '3.24', '2024.10'])
        );
    }

    public function testNumbersThatAreNoDateStayVersions(): void
    {
        // Monat 13 und mehr als acht Ziffern sind kein Datum
        $this->assertSame(['latest', '202613010', '20261301', '10', '1.0'], ImageController::sortTags(['1.0', '20261301', 'latest', '10', '202613010']));
    }
}
