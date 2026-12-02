<?php

namespace App\Tools;

use App\File\Traits\DataTrait;

/**
 * @property string $image
 * @property string $image_tag
 * @property ?string $startup_script
 * @property ?bool $allow_user_env
 * @property string $name
 * @property string $description
 * @property ?string $url
 * @property string $version
 * @property ?bool $tmpfs
 * @property ?array $privileged
 * @property ?int|string $timeout
 * @property ?string $watchdog
 * @property ?string $bashio_version
 * @property ?string $backup
 * @property ?array $map
 * @property ?array $ports
 * @property ?bool $ingress
 * @property ?int $ingress_port
 * @property ?bool $ingress_stream
 * @property ?string $panel_title
 * @property ?string $ingress_entry
 * @property ?bool $panel_admin
 * @property ?int $webui_port
 * @property ?string $webui_path
 * @property ?string $webui_scheme
 * @property ?string $webui
 * @property ?array $env_vars
 * @property ?string $icon_file
 * @property ?string $detected_pm
 * @property ?bool $version_fixation
 * @property ?bool $auto_update
 * @property ?array $ports_data
 */
class Webform
{
    use DataTrait;

    /** Werte, die das Formular im Feld detected_pm zeigt, solange kein Paketmanager bekannt ist */
    public const array PM_PLACEHOLDERS = ['', 'unknown', 'error', 'detecting...'];

    private bool $pmResolved = false;

    public function __construct(array $data)
    {
        $this->setData($data);
    }

    public function setIfDefined(object $object, string $keyForm, $default = null, null|string $keyObject = null, null|callable $callable = null): static
    {
        $keyObject = $keyObject !== null ? $keyObject : $keyForm;
        $callable = $callable !== null ? $callable : fn($value) => $object->{$keyObject} = $value;
        if (isset($this->{$keyForm})) {
            $callable($this->{$keyForm});
        } else {
            $callable($object->{$keyObject} ?? (is_callable($default) ? $default() : $default));
        }
        return $this;
    }

    public function setIfNotEmpty(object $object, string $keyForm, $default = null, null|string $keyObject = null, null|callable $callable = null): static
    {
        $keyObject = $keyObject !== null ? $keyObject : $keyForm;
        $callable = $callable !== null ? $callable : fn($value) => $object->{$keyObject} = $value;
        if ($this->isNotEmpty($keyForm)) {
            $callable($this->{$keyForm});
        } else if (isset($this->{$keyForm})) {
            $callable((is_callable($default) ? $default() : $default));
        } else {
            $callable($object->{$keyObject} ?? (is_callable($default) ? $default() : $default));
        }
        return $this;
    }

    public function isNotEmpty(string $key): bool
    {
        if (array_key_exists($key, $this->data) === false) {
            return false;
        }
        // Leer sind null, '' und [] – false, 0 und '0' sind echte Werte
        return !in_array($this->data[$key], [null, '', []], true);
    }

    public function extractDockerImageTag(): ?string
    {
        $image = $this->extractFullDockerImageName();
        if ($image === null) {
            return null;
        }
        return ImageReference::split($image)[1];
    }

    public function extractFullDockerImageName(): ?string
    {
        if (!isset($this->image)) {
            return null;
        }
        $image = $this->image;
        if (empty($image)) {
            return null;
        }
        [$name, $tag] = ImageReference::split($image);
        if ($tag === null) {
            $tag = isset($this->image_tag) ? $this->image_tag : 'latest';
        }
        return $name . ':' . $tag;
    }

    /**
     * Paketmanager des Images für HAOS_CONVERTER_PM und metadata.json.
     *
     * Ein echter Wert aus dem Formular wird übernommen – das Formular erkennt bei einem anderen Image neu.
     * Sonst aus dem Cache des Erkennen-Knopfs oder einmal pro Speichern neu erkannt (helper/detect_pm.sh fragt die
     * Registry); schlägt das fehl: "unknown".
     * Ohne Image bleibt es beim Formularwert (null, wenn keiner da ist).
     */
    public function detectedPm(): ?string
    {
        $pm = trim((string)$this->detected_pm);
        if ($this->pmResolved || !in_array($pm, self::PM_PLACEHOLDERS, true)) {
            return $pm === '' ? null : $pm;
        }
        $image = $this->extractFullDockerImageName();
        if ($image === null) {
            return $pm === '' ? null : $pm;
        }
        $this->pmResolved = true;
        $this->detected_pm = Scripts::detectPMCached($image) ?? 'unknown';
        return $this->detected_pm;
    }

    public function isQuirks(): bool
    {
        if (is_string($this->startup_script) && $this->startup_script !== '') {
            return true;
        }
        if ($this->allow_user_env === true) {
            return true;
        }
        foreach ($this->env_vars ?? [] as $env_var) {
            if (!empty($env_var['key']) && ($env_var['editable'] ?? false) === true) {
                return true;
            }
        }
        return false;
    }
}