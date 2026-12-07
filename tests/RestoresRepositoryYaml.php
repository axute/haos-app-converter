<?php

namespace Tests;

use App\App;
use App\File\Repository\RepositoryYaml;

/**
 * Für Tests, die Apps über AppService::save() anlegen: Das legt repository.yaml über RepositoryYaml::instance()
 * an, ein Objekt, das sich alle Tests eines Laufs teilen. Datei und Objekt werden nach jedem Test zurückgesetzt.
 */
trait RestoresRepositoryYaml
{
    private ?string $repositoryYaml = null;
    private array $repositoryData = [];

    protected function setUp(): void
    {
        $file = App::getDataDir() . '/repository.yaml';
        $this->repositoryYaml = is_file($file) ? file_get_contents($file) : null;
        $this->repositoryData = RepositoryYaml::instance()->getData();
    }

    protected function tearDown(): void
    {
        $file = App::getDataDir() . '/repository.yaml';
        $this->repositoryYaml === null ? @unlink($file) : file_put_contents($file, $this->repositoryYaml);
        RepositoryYaml::instance()->setData($this->repositoryData);
    }
}
