<?php

namespace Tests\Http;

use App\Http\Application;
use Slim\Psr7\Factory\ServerRequestFactory;
use Tests\AppTestCase;

/**
 * App-Details (GET /fragments/app-details/{slug}), gerendert über die echte Slim-App und das Twig-Template.
 */
class AppDetailsTest extends AppTestCase
{
    private static function details(string $slug): string
    {
        $request = (new ServerRequestFactory())->createServerRequest('GET', '/fragments/app-details/' . $slug);
        $response = Application::create()->handle($request);
        self::assertSame(200, $response->getStatusCode());
        return (string)$response->getBody();
    }

    private static function mounts(string $html): string
    {
        preg_match('#<strong>Mounts:</strong>\s*(.*?)\s*</div>#s', $html, $matches);
        return trim(preg_replace('/\s+/', ' ', $matches[1] ?? ''));
    }

    public function testMountsShowReadOnlyAndReadWriteCorrectly(): void
    {
        self::createApp('details_mounts', ['config.yaml' => <<<YAML
            name: Mounts
            arch: [amd64]
            map:
              - type: share
                read_only: true
              - type: ssl
                read_only: false
              - type: homeassistant_config
                read_only: true
                path: /ha
              - type: media
              - backup:rw
              - type: config
                read_only: false
            YAML]);

        $this->assertSame(
            'share (RO), ssl (RW), homeassistant_config:/ha (RO), media (RO), backup (RW), homeassistant_config:/config (RW)',
            self::mounts(self::details('details_mounts'))
        );
    }

    public function testAppWithoutMountsShowsDash(): void
    {
        self::createApp('details_no_mounts', ['config.yaml' => "name: No Mounts\narch: [amd64]\n"]);

        $this->assertSame('—', self::mounts(self::details('details_no_mounts')));
    }

    public function testHassioApiShowsRole(): void
    {
        self::createApp('details_role', ['config.yaml' => "name: Role\narch: [amd64]\nhassio_api: true\nhassio_role: manager\n"]);
        self::createApp('details_default_role', ['config.yaml' => "name: Default Role\narch: [amd64]\nhassio_api: true\n"]);

        $this->assertStringContainsString('<strong>Hassio API:</strong> Ja (Rolle: manager)', self::details('details_role'));
        $this->assertStringContainsString('<strong>Hassio API:</strong> Ja (Rolle: default)', self::details('details_default_role'));
    }
}
