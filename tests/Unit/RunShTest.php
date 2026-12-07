<?php

namespace Tests\Unit;

use App\Tools\Scripts;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * helper/run.sh, das Startskript jeder App im Quirks-Modus: exportiert die App-Optionen und startet das
 * ursprüngliche ENTRYPOINT/CMD des Images. Läuft hier mit /bin/sh in einem eigenen Wurzelverzeichnis
 * (HAOS_CONVERTER_ROOT) und einem PATH nur mit den nötigen Werkzeugen – ohne bash/curl versucht es nicht,
 * bashio aus dem Netz zu laden.
 */
class RunShTest extends TestCase
{
    private const string RUN_SH = __DIR__ . '/../../helper/run.sh';

    // Gibt jedes Argument in <…> aus, dann die Optionen OPT_TEXT und OPT_NUM
    private const array PRINT_ARGS = ['/bin/sh', '-c', 'printf "<%s>" "$0" "$@"; echo; printf "%s|%s\n" "$OPT_TEXT" "$OPT_NUM"'];

    private string $root = '';

    protected function setUp(): void
    {
        $this->root = TEST_DATA_DIR . '/runsh-' . bin2hex(random_bytes(4));
        mkdir($this->root . '/data', 0777, true);
        mkdir($this->root . '/run');
    }

    /** PATH mit den Werkzeugen, die run.sh braucht; jq nur, wenn gewünscht */
    private function path(bool $withJq): string
    {
        $bin = $this->root . '/bin-' . ($withJq ? 'jq' : 'nojq');
        if (!is_dir($bin)) {
            mkdir($bin);
            foreach (array_merge(['cat', 'dirname', 'grep', 'sed', 'mktemp', 'rm'], $withJq ? ['jq'] : []) as $tool) {
                $path = trim((string)shell_exec('command -v ' . $tool));
                $this->assertNotSame('', $path, "$tool is needed for this test");
                symlink($path, "$bin/$tool");
            }
        }
        return $bin;
    }

    private function runScript(array $entrypoint, array $cmd, array $options = [], bool $withJq = true, array $args = []): string
    {
        file_put_contents($this->root . '/run/original_entrypoint', Scripts::shellQuote($entrypoint));
        file_put_contents($this->root . '/run/original_cmd', Scripts::shellQuote($cmd));
        if ($options !== []) {
            // So schreibt der Supervisor die options.json: eingerückt, ein Schlüssel pro Zeile
            file_put_contents($this->root . '/data/options.json', json_encode($options, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES));
        }
        $command = 'env -i HAOS_CONVERTER_ROOT=' . escapeshellarg($this->root) . ' PATH=' . escapeshellarg($this->path($withJq))
            . ' /bin/sh ' . escapeshellarg(self::RUN_SH) . ' ' . implode(' ', array_map('escapeshellarg', $args)) . ' 2>&1';
        exec($command, $lines, $exitCode);
        $this->assertSame(0, $exitCode, implode("\n", $lines));
        return implode("\n", $lines);
    }

    /** Die letzten beiden Zeilen: Argumente und Optionen, wie PRINT_ARGS sie ausgibt */
    private static function lastLines(string $output): array
    {
        return array_slice(explode("\n", $output), -2);
    }

    public function testStartsTheOriginalCommandWithExactArguments(): void
    {
        $output = $this->runScript(self::PRINT_ARGS, ['first arg', 'a && b', '*', "it's"]);

        $this->assertSame(["<first arg><a && b><*><it's>", '|'], self::lastLines($output));
    }

    public function testShellFormCmdStaysOneScript(): void
    {
        // CMD in Shell-Form: Docker speichert ["/bin/sh", "-c", "<ganzes Skript>"]
        $output = $this->runScript([], ['/bin/sh', '-c', 'echo start && echo "two words"']);

        $this->assertSame(['start', 'two words'], array_slice(explode("\n", $output), -2));
    }

    public function testArgumentsFromHomeAssistantReplaceTheCommand(): void
    {
        $output = $this->runScript(self::PRINT_ARGS, ['ignored'], args: ['/bin/sh', '-c', 'echo from-ha']);

        $this->assertSame('from-ha', trim($output));
    }

    public function testOldFormatIsSplitAtSpacesWithoutGlobbing(): void
    {
        // Ältere Converter-Versionen schrieben die Argumente nur mit Leerzeichen verbunden
        file_put_contents($this->root . '/run/original_entrypoint', '');
        file_put_contents($this->root . '/run/original_cmd', '/bin/echo a * b');
        exec('env -i HAOS_CONVERTER_ROOT=' . escapeshellarg($this->root) . ' PATH=' . escapeshellarg($this->path(true))
            . ' /bin/sh ' . escapeshellarg(self::RUN_SH) . ' 2>&1', $lines, $exitCode);

        $this->assertSame(0, $exitCode);
        $this->assertSame('a * b', end($lines));
    }

    public static function exporters(): array
    {
        // Der Rückfall ohne jq liest nur Werte ohne " (im JSON stünde dort \"), mit jq geht alles
        return [
            'with jq'             => [true, 'say "hi" $(touch %s) `touch %s` it\'s'],
            'fallback without jq' => [false, 'say hi $(touch %s) `touch %s` it\'s'],
        ];
    }

    #[DataProvider('exporters')]
    public function testOptionsAreExportedAsTextNeverRun(bool $withJq, string $text): void
    {
        $marker = $this->root . '/pwned';
        $text = sprintf($text, $marker, $marker);
        $output = $this->runScript(self::PRINT_ARGS, [], [
            'OPT_TEXT'  => $text,
            'OPT_NUM'   => 42,
            'bad-key'   => 'ignored',
            'env_vars'  => ['A=1'],
        ], $withJq);

        $this->assertFileDoesNotExist($marker, 'an option value was executed');
        $this->assertSame("$text|42", self::lastLines($output)[1]);
    }

    public function testFallbackSkipsValuesItCannotParse(): void
    {
        $output = $this->runScript(self::PRINT_ARGS, [], ['OPT_TEXT' => 'with "quotes"', 'OPT_NUM' => 7], withJq: false);

        $this->assertSame('|7', self::lastLines($output)[1]);
    }

    /**
     * PATH mit einem curl-Stub: protokolliert jeden Aufruf (ein Argument pro Zeile) und antwortet sofort,
     * als liefe der MCP-Server schon und nähme der Supervisor die Discovery an.
     */
    private function pathWithCurlStub(): string
    {
        $bin = $this->path(true);
        $stub = $bin . '/curl';
        file_put_contents($stub, "#!/bin/sh\n{ for arg in \"\$@\"; do printf '%s\\n' \"\$arg\"; done; echo ---; } >> " . escapeshellarg($this->root . '/curl.log') . "\nexit 0\n");
        chmod($stub, 0755);
        return $bin;
    }

    /** Die Discovery-Anfrage aus dem curl-Protokoll (wartet kurz, sie läuft im Hintergrund) */
    private function discoveryRequest(): array
    {
        $log = $this->root . '/curl.log';
        for ($i = 0; $i < 50 && (!is_file($log) || !str_contains(file_get_contents($log), '/discovery')); $i++) {
            usleep(100_000);
        }
        $this->assertFileExists($log, 'curl was called');
        foreach (explode("---\n", file_get_contents($log)) as $call) {
            $args = explode("\n", rtrim($call, "\n"));
            if (end($args) === 'http://supervisor/discovery') {
                return $args;
            }
        }
        $this->fail('no discovery request: ' . file_get_contents($log));
    }

    private function runWithMcp(array $env, string $script = self::RUN_SH): string
    {
        file_put_contents($this->root . '/run/original_entrypoint', '');
        file_put_contents($this->root . '/run/original_cmd', Scripts::shellQuote(['/bin/sh', '-c', 'echo app-started']));
        file_put_contents($this->root . '/data/options.json', json_encode(['MY_TOKEN' => 'secret "with" quotes']));
        $vars = ['HAOS_CONVERTER_ROOT' => $this->root, 'PATH' => $this->pathWithCurlStub(), 'HOSTNAME' => 'local-my-app', 'SUPERVISOR_TOKEN' => 'supervisor-token'] + $env;
        $command = 'env -i ' . implode(' ', array_map(fn($k, $v) => $k . '=' . escapeshellarg($v), array_keys($vars), $vars))
            . ' /bin/sh ' . escapeshellarg($script) . ' 2>&1';
        exec($command, $lines, $exitCode);
        $this->assertSame(0, $exitCode, implode("\n", $lines));
        return implode("\n", $lines);
    }

    /**
     * In erzeugten Apps liegt announce_mcp.sh nicht daneben: RunSh setzt ihren Inhalt in run.sh ein
     */
    public function testGeneratedRunShHasTheAnnouncementInside(): void
    {
        $generated = (string)new \App\File\App\RunSh(\App\App::get('runsh_generated'));
        $this->assertStringNotContainsString(\App\File\App\RunSh::INCLUDE_ANNOUNCE_MCP, $generated);
        $script = $this->root . '/run.sh';
        file_put_contents($script, $generated);

        $this->runWithMcp(['HAOS_CONVERTER_MCP_PORT' => '8080'], $script);

        $args = $this->discoveryRequest();
        $body = json_decode($args[array_search('-d', $args, true) + 1], true);
        $this->assertSame('http://local-my-app:8080/mcp', $body['config']['url']);
    }

    public function testMcpServerIsAnnouncedToTheSupervisor(): void
    {
        $output = $this->runWithMcp(['HAOS_CONVERTER_MCP_PORT' => '5678', 'HAOS_CONVERTER_MCP_PATH' => '/mcp-server/http', 'HAOS_CONVERTER_MCP_TOKEN_VAR' => 'MY_TOKEN']);

        $this->assertStringContainsString('app-started', $output, 'the app starts without waiting for the announcement');
        $args = $this->discoveryRequest();
        $this->assertContains('Authorization: Bearer supervisor-token', $args);
        $body = json_decode($args[array_search('-d', $args, true) + 1], true);
        $this->assertSame([
            'service' => 'mcp',
            'config'  => ['url' => 'http://local-my-app:5678/mcp-server/http', 'token' => 'secret "with" quotes'],
        ], $body);
    }

    public function testMcpPathDefaultsAndNoTokenWithoutVariable(): void
    {
        $this->runWithMcp(['HAOS_CONVERTER_MCP_PORT' => '8080']);

        $args = $this->discoveryRequest();
        $body = json_decode($args[array_search('-d', $args, true) + 1], true);
        $this->assertSame(['service' => 'mcp', 'config' => ['url' => 'http://local-my-app:8080/mcp']], $body);
    }

    public function testNoAnnouncementWithoutMcp(): void
    {
        $this->runWithMcp([]);
        usleep(300_000);

        $log = $this->root . '/curl.log';
        $this->assertFalse(is_file($log) && str_contains(file_get_contents($log), '/discovery'));
    }
}
