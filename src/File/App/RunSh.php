<?php

namespace App\File\App;

use App\File\FileAbstract;
use App\Tools\Webform;

class RunSh extends FileAbstract
{
    protected bool $active = false;

    /** Zeile in helper/run.sh, an deren Stelle die erzeugte App den Inhalt von helper/announce_mcp.sh bekommt */
    public const string INCLUDE_ANNOUNCE_MCP = '. "$(dirname "$0")/announce_mcp.sh"';

    public function __toString(): string
    {
        $helper = __DIR__ . '/../../../helper/';
        $announce = preg_replace('/^#!.*\n/', '', file_get_contents($helper . 'announce_mcp.sh'));
        return str_replace(self::INCLUDE_ANNOUNCE_MCP, rtrim($announce, "\n"), file_get_contents($helper . 'run.sh'));
    }

    public function getFilename(): string
    {
        return 'run.sh';
    }

    public function loadFileContent(): static
    {
        $this->active = $this->isFile();
        return $this;
    }

    public function jsonSerialize(): array
    {
        return [];
    }

    public function updateFromWebui(Webform $webform): static
    {
        $this->active = $webform->isQuirks();
        return $this->saveFileContent();
    }

    public function saveFileContent(): static
    {
        if ($this->active) {
            $this->saveFile();
            return $this;
        }
        return $this->clearFile();
    }

    public function getForWebUi(): array
    {
        return $this->jsonSerialize();
    }
}