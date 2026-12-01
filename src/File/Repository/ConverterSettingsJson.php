<?php

namespace App\File\Repository;

use App\File\App\Defaults\ConfigYaml as Defaults;
use App\File\FileAbstract;
use App\File\Traits\DataTrait;
use App\File\Traits\TypeJsonTrait;
use App\Repository;
use App\Tools\Webform;
use InvalidArgumentException;

/**
 * Einstellungen des Converters selbst – getrennt von repository.yaml, die Home Assistant liest.
 *
 * @property ?string $map_type_names Defaults::MAP_TYPE_NAMES_LEGACY oder Defaults::MAP_TYPE_NAMES_APP
 */
class ConverterSettingsJson extends FileAbstract
{
    use DataTrait;
    use TypeJsonTrait;

    public static function instance(): static
    {
        static $instance = null;
        if ($instance === null) {
            $instance = new self(new Repository());
        }
        return $instance;
    }

    public function getFilename(): string
    {
        return '.converter.json';
    }

    public function getMapTypeNames(): string
    {
        return $this->map_type_names ?? Defaults::MAP_TYPE_NAMES_LEGACY;
    }

    public function setMapTypeNames(string $names): static
    {
        if (!in_array($names, [Defaults::MAP_TYPE_NAMES_LEGACY, Defaults::MAP_TYPE_NAMES_APP], true)) {
            throw new InvalidArgumentException('Invalid map type names: ' . var_export($names, true));
        }
        $this->map_type_names = $names;
        return $this;
    }

    public function jsonSerialize(): array
    {
        $data = $this->getData();
        ksort($data);
        return $data;
    }

    public function updateFromWebui(Webform $webform): static
    {
        if ($webform->isNotEmpty('map_type_names')) {
            $this->setMapTypeNames($webform->map_type_names);
        }
        return $this->saveFileContent();
    }

    public function getForWebUi(): array
    {
        return ['map_type_names' => $this->getMapTypeNames()];
    }
}
