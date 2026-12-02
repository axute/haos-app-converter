<?php

namespace App\Controllers;

use App\App;
use App\Repository;
use App\Tools\Archive\GithubRepository;
use App\File\App\Defaults\Dockerfile;
use App\File\Repository\RepositoryYaml;
use App\Tools\{Archiver, Bashio, Converter, Crane, Logger, Remover};
use Exception;
use Psr\Http\Message\{ResponseInterface as Response, ServerRequestInterface as Request};
use RuntimeException;

class AppController extends ControllerAbstract
{
    /** Metadaten, die POST /apps/{slug}/metadata ändern darf (Schalter in der App-Liste und im Formular) */
    private const array EDITABLE_METADATA = ['version_fixation', 'auto_update'];

    public static function list(Request $request, Response $response): Response
    {
        return self::success($response, [
            'apps'       => App::list(),
            'repository' => RepositoryYaml::instance()->getData()
        ]);
    }

    public static function convert(Request $request, Response $response, string $slug, string $tag): Response
    {
        if (empty($slug)) {
            return self::errorMessage($response, new RuntimeException('Slug should not be empty'));
        }
        try {
            if ($slug === Converter::SLUG) {
                // haos-app-converter exists
                $app = App::get($slug)->update(Converter::selfConvert($tag));
            } else {
                // any other existing app
                $app = App::get($slug);
            }
            $app->dockerfile->image_tag = $tag;
            $app->increaseVersion();
            return self::success($response, [
                'status' => 'success',
                'path'   => realpath($app->getAppDir())
            ]);
        } catch (Exception $e) {
            return self::errorMessage($response, $e);
        }
    }

    public static function get(Request $request, Response $response, string $slug): Response
    {
        try {
            return self::success($response, App::get($slug)->getData());
        } catch (Exception $e) {
            return self::errorMessage($response, $e);
        }
    }

    public static function getBashioVersions(Request $request, Response $response): Response
    {
        return self::success($response, Bashio::getVersions());
    }

    public static function updateMetadata(Request $request, Response $response, string $slug): Response
    {
        try {
            $body = (string)$request->getBody();
            $data = json_decode($body, true) ?? [];
            if (!is_array($data)) {
                return self::errorMessage($response, 'Invalid metadata');
            }
            // Nur die Schalter der Oberfläche; alles andere (z. B. original_cmd) entsteht beim Generieren
            foreach ($data as $key => $value) {
                if (!in_array($key, self::EDITABLE_METADATA, true)) {
                    return self::errorMessage($response, "Metadata '$key' cannot be changed here");
                }
                if (!is_bool($value)) {
                    return self::errorMessage($response, "Metadata '$key' must be true or false");
                }
            }
            $metadataJson = App::get($slug)->metadataJson;
            foreach ($data as $key => $value) {
                $metadataJson->{$key} = $value;
            }
            $metadataJson->saveFileContent();

            App::get($slug)->mergeVersion();
            return self::success($response, [
                'status' => 'success',
                'slug'   => $slug,
                'saved'  => $data
            ]);
        } catch (Exception $e) {
            return self::errorMessage($response, $e);
        }
    }

    public static function delete(Request $request, Response $response, string $slug): Response
    {
        // System app cannot be deleted
        if ($slug === Converter::SLUG) {
            return self::errorMessage($response, 'System app cannot be deleted', 403);
        }
        try {
            Remover::removeApp($slug);
            return self::success($response, ['status' => 'success']);
        } catch (Exception $e) {
            return self::errorMessage($response, $e);
        }
    }

    public static function generate(Request $request, Response $response): Response
    {
        try {
            $data = json_decode((string)$request->getBody(), true);
            $app = is_array($data) ? App::detectOrCreate($data) : null;
            if ($app === null) {
                return self::errorMessage($response, 'Either slug or name is required');
            }
            $app->update($data)->save();
            RepositoryYaml::instance()->ensureExists();
            return self::success($response, [
                'status' => 'success',
                'slug'   => $app->slug,
                'path'   => realpath($app->getAppDir())
            ]);
        } catch (Exception $e) {
            return self::errorMessage($response, $e);
        }
    }

    public static function download(Request $request, Response $response, string $slug): Response
    {
        $zipFile = null;
        try {
            $zipFile = Archiver::zipApp($slug);
            $response->getBody()->write(file_get_contents($zipFile));
            return $response
                ->withHeader('Content-Type', 'application/zip')
                ->withHeader('Content-Disposition', 'attachment; filename="' . $slug . '.zip"')
                ->withHeader('Pragma', 'no-cache')
                ->withHeader('Expires', '0');
        } catch (Exception $e) {
            return self::errorMessage($response, $e);
        } finally {
            // Das ZIP wird nur für diese Antwort gebraucht
            if ($zipFile !== null && is_file($zipFile)) {
                unlink($zipFile);
            }
        }
    }

    public static function upload(Request $request, Response $response): Response
    {
        $uploadedFiles = $request->getUploadedFiles();
        if (empty($uploadedFiles['app_zip'])) {
            // Über post_max_size verwirft PHP den ganzen Request-Body, dann fehlt auch die Datei
            return self::errorMessage($response, 'No file uploaded (or the request is larger than post_max_size = ' . ini_get('post_max_size') . ')');
        }

        $uploadedFile = $uploadedFiles['app_zip'];
        if ($uploadedFile->getError() !== UPLOAD_ERR_OK) {
            return self::errorMessage($response, match ($uploadedFile->getError()) {
                UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE => 'The file is larger than the server allows (upload_max_filesize = ' . ini_get('upload_max_filesize') . ')',
                UPLOAD_ERR_PARTIAL                        => 'The file was only partially uploaded, please try again',
                UPLOAD_ERR_NO_FILE                        => 'No file uploaded',
                default                                   => 'Upload error: ' . $uploadedFile->getError(),
            });
        }

        $filename = $uploadedFile->getClientFilename();
        $slug = pathinfo($filename, PATHINFO_FILENAME);
        if (App::isValidSlug($slug) === false) {
            return self::errorMessage($response, "Invalid app name '$slug': only letters, digits, '.', '_' and '-' are allowed");
        }

        if (is_dir(App::getDataDir() . '/' . $slug)) {
            return self::errorMessage($response, "App with slug '$slug' already exists");
        }

        $tempFile = tempnam(sys_get_temp_dir(), 'app_zip');
        $uploadedFile->moveTo($tempFile);

        try {
            $result = Archiver::checkFiles($tempFile, slug: $slug);
            if ($result !== null) {
                throw new RuntimeException($result);
            }

            $destination = App::getDataDir() . '/' . $slug;
            Archiver::unzip($tempFile, $destination);
            $var = App::get($slug);
            $var->config->slug = $slug;
            if ($var->config->{'image'} !== null) {
                $crane = new Crane($var->config->{'image'});
                if ($crane->isValid()) {
                    $var->dockerfile->image = $crane->image;
                    $var->dockerfile->image_tag = $crane->image_tag;
                }
            }
            $var->config->saveFileContent();
            RepositoryYaml::instance()->ensureExists();

            return self::success($response, [
                'status' => 'success',
                'slug'   => $slug
            ]);
        } catch (Exception $e) {
            return self::errorMessage($response, $e);
        } finally {
            if (file_exists($tempFile)) {
                unlink($tempFile);
            }
        }
    }

    /**
     * Apps eines GitHub-Repos für die Import-Auswahl (POST /apps/import/preview, Body {"url": "..."}).
     */
    public static function importPreview(Request $request, Response $response): Response
    {
        try {
            $repository = self::openGithubRepository($request);
            return self::success($response, [
                'status'     => 'success',
                'repository' => $repository->getName(),
                'apps'       => $repository->preview(),
            ]);
        } catch (Exception $e) {
            return self::errorMessage($response, $e);
        }
    }

    /**
     * Gewählte Apps aus einem GitHub-Repo importieren (POST /apps/import, Body {"url", "slugs": [...], "replace": bool}).
     * Vorhandene Apps werden nur mit replace: true ersetzt, sonst übersprungen.
     */
    public static function import(Request $request, Response $response): Response
    {
        try {
            $repository = self::openGithubRepository($request);
            $data = json_decode((string)$request->getBody(), true) ?? [];
            $slugs = array_values(array_filter((array)($data['slugs'] ?? []), 'is_string'));
            if ($slugs === []) {
                return self::errorMessage($response, 'No apps selected');
            }
            $replace = ($data['replace'] ?? false) === true;
            $imported = [];
            $skipped = [];
            foreach ($slugs as $slug) {
                try {
                    $repository->importApp($slug, $replace);
                    $imported[] = $slug;
                } catch (Exception $e) {
                    Logger::error("Import of '$slug' failed", $e);
                    $skipped[] = ['slug' => $slug, 'message' => $e->getMessage()];
                }
            }
            if ($imported !== []) {
                RepositoryYaml::instance()->ensureExists();
            }
            return self::success($response, [
                'status'   => 'success',
                'imported' => $imported,
                'skipped'  => $skipped,
            ]);
        } catch (Exception $e) {
            return self::errorMessage($response, $e);
        }
    }

    private static function openGithubRepository(Request $request): Repository
    {
        $data = json_decode((string)$request->getBody(), true) ?? [];
        $url = trim((string)($data['url'] ?? ''));
        // Nur GitHub-URLs: open() würde sonst auch lokale ZIP-Dateien auf dem Server öffnen
        if (GithubRepository::isGithubUrl($url) === false) {
            throw new RuntimeException('Please enter a GitHub repository URL like https://github.com/<owner>/<repo>');
        }
        $archive = new GithubRepository();
        if ($archive->open($url) !== true) {
            throw new RuntimeException('The downloaded repository archive could not be opened');
        }
        return new Repository($archive);
    }

    public static function checkImageUpdate(Request $request, Response $response, string $slug): Response
    {
        $dataDir = App::getDataDir();
        try {
            $image = App::get($slug)->dockerfile->image;
            $tag = App::get($slug)->dockerfile->image_tag;
        } catch (Exception $e) {
            return self::errorMessage($response, $e);
        }

        if (empty($image)) {
            return self::errorMessage($response, 'Could not detect image in Dockerfile', 200);
        }

        $fullImage = $image . ':' . $tag;
        $cacheFile = $dataDir . '/.cache/update_check_' . md5($fullImage) . '.json';
        $force = $request->getQueryParams()['force'] ?? false;

        // Cache für 6 Stunden (außer force=1)
        if (!$force && file_exists($cacheFile) && (time() - filemtime($cacheFile) < 21600)) {
            return self::success($response, json_decode(file_get_contents($cacheFile), true));
        }

        $result = [
            'status'      => 'success',
            'slug'        => $slug,
            'image'       => $fullImage,
            'current_tag' => $tag
        ];
        $crane = new Crane($fullImage);
        // Eigener Cache abgelaufen (oder force): Tags neu holen – der crane-Tag-Cache selbst läuft nie ab
        $updates = $crane->getPossibleUpdates(true);
        $result = array_merge($result, $updates);

        $architectures = $crane->getArchitectures();
        $result['architectures'] = [];
        foreach ($architectures as $arch) {
            $result['architectures'][] = [
                'name' => $arch,
                'lts'  => in_array($arch, Dockerfile::ARCHITECTURES_SUPPORTED_LONGTERM)
            ];
        }

        if (!is_dir(dirname($cacheFile))) {
            mkdir(dirname($cacheFile), 0777, true);
        }
        file_put_contents($cacheFile, json_encode($result));
        return self::success($response, $result);
    }
}
