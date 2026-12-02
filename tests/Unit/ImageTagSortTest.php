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
}
