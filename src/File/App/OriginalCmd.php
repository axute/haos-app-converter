<?php

namespace App\File\App;

use App\File\FileAbstract;
use App\File\Traits\AppFileTrait;
use App\Tools\Converter;
use App\Tools\Crane;
use App\Tools\Scripts;
use App\Tools\Webform;

class OriginalCmd extends FileAbstract
{
    public ?string $original_cmd = null;

    public function loadFileContent(): static
    {
        $this->original_cmd = $this->isFile() ? $this->loadFile() : '';
        return $this;
    }

    public function getFilename(): string
    {
        return 'original_cmd';
    }

    public function __toString(): string
    {
        if (!empty($this->original_cmd)) {
            return $this->original_cmd;
        }
        return '';
    }

    public function jsonSerialize(): array
    {
        return [
            'original_cmd' => $this->original_cmd,
        ];
    }

    public function updateFromWebui(Webform $webform): static
    {
        $this->original_cmd = $webform->isQuirks() ? Scripts::shellQuote(Crane::i($webform->extractFullDockerImageName())->getCmdArgs() ?? []) : null;
        return $this->saveFileContent();
    }

    public function saveFileContent(): static
    {
        if ($this->original_cmd !== null) {
            $this->saveFile();
            return $this;
        }
        return $this->clearFile();
    }

    /**
     * Die Datei hält die Argumente für run.sh quotiert ('sh' '-c' '…'); die Oberfläche bekommt sie lesbar
     * mit Leerzeichen verbunden, wie vor dem Quotieren. Das ältere Format steht schon so in der Datei.
     */
    public function getForWebUi(): array
    {
        $data = $this->jsonSerialize();
        if (is_string($this->original_cmd)) {
            $args = Scripts::shellUnquote($this->original_cmd);
            if ($args !== null) {
                $data['original_cmd'] = implode(' ', $args);
            }
        }
        return $data;
    }
}