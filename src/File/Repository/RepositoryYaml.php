<?php

namespace App\File\Repository;

use App\File\FileAbstract;
use App\File\Traits\DataTrait;
use App\File\Traits\TypeYamlTrait;
use App\Repository;
use App\Tools\Converter;
use App\Tools\Webform;

/**
 * repository.yaml des Datenverzeichnisses – Home Assistant lädt das Repository nur mit gültiger Datei ("name" ist Pflicht).
 *
 * Gespeichert wird nur ausdrücklich (saveFileContent, ensureExists) – Lesen ändert die Datei nie.
 *
 * @property string $name
 * @property string|null $maintainer
 * @property string|null $url
 */
class RepositoryYaml extends FileAbstract
{
    use DataTrait;
    use TypeYamlTrait;

    public static function instance(): static
    {
        static $instance = null;
        if ($instance === null) {
            $instance = new self(new Repository());
        }
        return $instance;
    }

    /**
     * Reihenfolge der vorhandenen Datei bleibt erhalten, neue Keys kommen ans Ende.
     */
    public function jsonSerialize(): array
    {
        return $this->getData();
    }

    /**
     * Legt eine gültige repository.yaml mit Standardwerten an, falls noch keine existiert (z.B. bei der ersten App).
     */
    public function ensureExists(): static
    {
        if ($this->isFile() || !empty($this->name)) {
            return $this;
        }
        $this->name = Converter::DEFAULT_REPOSITORY_NAME;
        $this->maintainer = $this->maintainer ?? Converter::NAME;
        return $this->saveFileContent();
    }

    public function getFilename(): string
    {
        return 'repository.yaml';
    }

    public function updateFromWebui(Webform $webform): static
    {
        if ($webform->isNotEmpty('name')) {
            $this->name = $webform->name;
        } else {
            $this->name = $this->name ?? '';
        }
        if ($webform->isNotEmpty('maintainer')) {
            $this->maintainer = $webform->maintainer;
        } else {
            $this->maintainer = $this->maintainer ?? '';
        }
        if ($webform->isNotEmpty('url')) {
            $this->url = $webform->url;
        } else {
            $this->url = $this->url ?? null;
        }
        $this->saveFileContent();
        return $this;
    }

    public function getForWebUi(): array
    {
        return $this->jsonSerialize();
    }
}
