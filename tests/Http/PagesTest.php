<?php

namespace Tests\Http;

use App\Http\Application;
use App\Tools\Converter;
use App\Tools\Logger;
use Slim\Psr7\Factory\ServerRequestFactory;
use Tests\AppTestCase;

/**
 * Seiten und htmx-Fragmente, gerendert über die echte Slim-App und die Twig-Templates.
 */
class PagesTest extends AppTestCase
{
    private static function page(string $path): string
    {
        $response = Application::create()->handle((new ServerRequestFactory())->createServerRequest('GET', $path));
        self::assertSame(200, $response->getStatusCode());
        return (string)$response->getBody();
    }

    /** HTML eines Eintrags der App-Liste: vom Element mit der ID des Update-Status bis zum Info-Bereich der App */
    private static function listEntry(string $html, string $slug): string
    {
        $start = strpos($html, 'id="update-status-' . $slug . '"');
        $end = strpos($html, 'id="app-info-' . $slug . '"');
        self::assertNotFalse($start, "$slug is listed");
        self::assertNotFalse($end);
        return substr($html, $start, $end - $start);
    }

    public function testIndexPageRenders(): void
    {
        $html = self::page('/');

        $this->assertStringContainsString('<title>', $html);
        $this->assertStringContainsString(Converter::NAME, $html);
        $this->assertStringContainsString("selfConvert('" . Converter::SLUG . "')", $html);
    }

    public function testAppListShowsAppsWithActions(): void
    {
        self::createAppFromFixture('dockhand', 'pages_dockhand');

        $entry = self::listEntry(self::page('/fragments/app-list'), 'pages_dockhand');

        $this->assertStringContainsString('fnsys/dockhand:v1.0.17', self::page('/fragments/app-list'));
        $this->assertStringContainsString("deleteApp('pages_dockhand')", $entry);
        $this->assertMatchesRegularExpression('/id="vf_pages_dockhand"\s+checked/', $entry, 'version_fixation is shown');
    }

    public function testConverterItselfIsMarkedAsSystemAppWithoutDeleteButton(): void
    {
        self::createApp(Converter::SLUG, [
            'config.yaml' => "name: HAOS App Converter\nversion: 1.0.0\narch: [amd64]\n",
            'Dockerfile'  => "FROM " . Converter::PUBLIC_IMAGE_NAME . ":latest\n",
        ]);

        $entry = self::listEntry(self::page('/fragments/app-list'), Converter::SLUG);

        $this->assertStringContainsString('>System</span>', $entry);
        $this->assertStringNotContainsString('deleteApp(', $entry);
    }

    public function testAppListEscapesAppNames(): void
    {
        self::createApp('pages_escape', ['config.yaml' => "name: '<img src=x onerror=alert(1)>'\narch: [amd64]\n"]);

        $html = self::page('/fragments/app-list');

        $this->assertStringNotContainsString('<img src=x', $html);
        $this->assertStringContainsString('&lt;img src=x onerror=alert(1)&gt;', $html);
    }

    public function testLogsShowTheLastThousandLinesEscaped(): void
    {
        $id = bin2hex(random_bytes(4));
        for ($i = 0; $i <= 1000; $i++) {
            Logger::log(sprintf('logs-%s #%04d', $id, $i));
        }
        Logger::log("logs-$id <script>alert(1)</script>");

        $html = self::page('/fragments/logs');

        $this->assertStringNotContainsString("logs-$id #0001", $html, 'older lines are cut off');
        $this->assertStringContainsString("logs-$id #0002", $html);
        $this->assertStringContainsString("logs-$id #1000", $html);
        $this->assertStringContainsString("logs-$id &lt;script&gt;", $html);
        $this->assertStringNotContainsString('<script>alert(1)', $html);
    }
}
