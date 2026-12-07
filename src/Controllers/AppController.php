<?php

namespace App\Controllers;

use App\App;
use App\Repository;
use App\Service\ActionNotAllowedException;
use App\Service\AppService;
use App\Tools\Archive\GithubRepository;
use App\File\Repository\RepositoryYaml;
use App\Tools\{Archiver, Bashio, Crane, Logger};
use Exception;
use Psr\Http\Message\{ResponseInterface as Response, ServerRequestInterface as Request};
use RuntimeException;

class AppController extends ControllerAbstract
{
    public static function list(Request $request, Response $response): Response
    {
        return self::success($response, [
            'apps'       => AppService::list(),
            'repository' => RepositoryYaml::instance()->getData()
        ]);
    }

    public static function convert(Request $request, Response $response, string $slug, string $tag): Response
    {
        try {
            $app = AppService::setImageTag($slug, $tag);
            return self::success($response, [
                'status' => 'success',
                'path'   => AppService::path($app)
            ]);
        } catch (Exception $e) {
            return self::errorMessage($response, $e);
        }
    }

    public static function get(Request $request, Response $response, string $slug): Response
    {
        try {
            return self::success($response, AppService::get($slug));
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
            $data = json_decode((string)$request->getBody(), true) ?? [];
            if (!is_array($data)) {
                return self::errorMessage($response, 'Invalid metadata');
            }
            return self::success($response, [
                'status' => 'success',
                'slug'   => $slug,
                'saved'  => AppService::updateMetadata($slug, $data)
            ]);
        } catch (Exception $e) {
            return self::errorMessage($response, $e);
        }
    }

    public static function delete(Request $request, Response $response, string $slug): Response
    {
        try {
            AppService::delete($slug);
            return self::success($response, ['status' => 'success']);
        } catch (ActionNotAllowedException $e) {
            return self::errorMessage($response, $e, 403);
        } catch (Exception $e) {
            return self::errorMessage($response, $e);
        }
    }

    public static function generate(Request $request, Response $response): Response
    {
        try {
            $data = json_decode((string)$request->getBody(), true);
            $app = AppService::save(is_array($data) ? $data : []);
            return self::success($response, [
                'status' => 'success',
                'slug'   => $app->slug,
                'path'   => AppService::path($app)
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
        try {
            $result = AppService::checkUpdate($slug, !empty($request->getQueryParams()['force']));
        } catch (Exception $e) {
            return self::errorMessage($response, $e);
        }
        // Ohne Image im Dockerfile: Fehlermeldung mit 200, die Liste zeigt sie im Badge
        return $result['status'] === 'error'
            ? self::errorMessage($response, $result['message'], 200)
            : self::success($response, $result);
    }
}
