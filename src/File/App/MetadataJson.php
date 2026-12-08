<?php

namespace App\File\App;

use App\File\App\Defaults\MetadataJson as Defaults;
use App\File\FileAbstract;
use App\File\Traits\DataTrait;
use App\File\Traits\TypeJsonTrait;
use App\Tools\Crane;
use App\Tools\Webform;

/**
 * @property ?bool $auto_update
 * @property ?string $bashio_version
 * @property ?string $detected_pm
 * @property ?bool $has_startup_script
 * @property ?string $original_cmd
 * @property ?string $original_entrypoint
 * @property ?bool $quirks
 * @property ?bool $version_fixation
 * @property mixed $allow_user_env
 * @property ?bool $apparmor_profile eigenes AppArmor-Profil (apparmor.txt) gewünscht
 * @property array $security_rating
 */
class MetadataJson extends FileAbstract
{
    use DataTrait;
    use TypeJsonTrait;


    public function __set(string $key, mixed $value): void
    {
        if (in_array($key, Defaults::ALLOWED_KEYS)) {
            $this->data[$key] = $value;
        }
    }

    public function getFilename(): string
    {
        return 'metadata.json';
    }

    public function jsonSerialize(): array
    {
        $this->security_rating = $this->archive->config->getSecurityRating();
        $data = $this->getData();
        ksort($data);
        return $data;
    }
    public function updateFromWebUi(Webform $webform): static
    {
        $this->quirks = $webform->isQuirks();
        if ($webform->extractFullDockerImageName() !== null) {
            $this->detected_pm = $webform->detectedPm();
        }
        $webform->setIfDefined($this, 'allow_user_env', false);
        if (isset($webform->apparmor_custom)) {
            // Nur gespeichert, wenn eingeschaltet – sonst fehlt der Key wie bisher
            if ($webform->apparmor_custom === true && $webform->apparmor !== false) {
                $this->apparmor_profile = true;
            } else {
                unset($this->data['apparmor_profile']);
            }
        }
        $webform->setIfDefined($this, 'bashio_version');
        $webform->setIfDefined($this, 'version_fixation', false);
        $webform->setIfNotEmpty($this, 'auto_update', false);
        if ((string)$webform->startup_script !== '') {
            $this->has_startup_script = true;
        } else {
            $this->has_startup_script = $this->has_startup_script ?? false;
        }

        $extractImage = $webform->extractFullDockerImageName();
        if ($extractImage !== null) {
            $crane = new Crane($extractImage);
            // Metadaten initial speichern/laden
            $this->original_cmd = $crane->getCmd('');
            $this->original_entrypoint = $crane->getEntrypoint('');
        }
        return $this->saveFileContent();
    }

    public function getForWebUi(): array
    {
        return $this->jsonSerialize();
    }
}