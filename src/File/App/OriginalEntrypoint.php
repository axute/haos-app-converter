<?php

namespace App\File\App;

use App\File\FileAbstract;
use App\Tools\Crane;
use App\Tools\Scripts;
use App\Tools\Webform;

class OriginalEntrypoint extends FileAbstract
{
    public ?string $original_entrypoint = null;

    public function loadFileContent(): static
    {
        $this->original_entrypoint = $this->isFile() ? $this->loadFile(): '';
        return $this;
    }

    public function getFilename(): string
    {
        return 'original_entrypoint';
    }

    public function __toString(): string
    {
        if(!empty($this->original_entrypoint)) {
            return $this->original_entrypoint;
        }
        return '';
    }

    public function saveFileContent(): static
    {
        if($this->original_entrypoint !== null) {
            $this->saveFile();
            return $this;
        }
        return $this->clearFile();
    }


    public function jsonSerialize(): array
    {
        return [
            'original_entrypoint' => $this->original_entrypoint,
        ];
    }

    public function updateFromWebui(Webform $webform): static
    {
        $this->original_entrypoint = $webform->isQuirks() ? Scripts::shellQuote(Crane::i($webform->extractFullDockerImageName())->getEntrypointArgs() ?? []) : null;
        return $this->saveFileContent();
    }

    /**
     * Die Datei hält die Argumente für run.sh quotiert ('sh' '-c' '…'); die Oberfläche bekommt sie lesbar
     * mit Leerzeichen verbunden, wie vor dem Quotieren. Das ältere Format steht schon so in der Datei.
     */
    public function getForWebUi(): array
    {
        $data = $this->jsonSerialize();
        if (is_string($this->original_entrypoint)) {
            $args = Scripts::shellUnquote($this->original_entrypoint);
            if ($args !== null) {
                $data['original_entrypoint'] = implode(' ', $args);
            }
        }
        return $data;
    }
}