<?php

namespace App\Services;

use App\Models\Pasukan;
use App\Models\Pemain;
use DOMDocument;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Process;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use InvalidArgumentException;
use PhpOffice\PhpWord\Settings;
use PhpOffice\PhpWord\TemplateProcessor;
use RuntimeException;
use setasign\Fpdi\Fpdi;
use Throwable;
use ZipArchive;

class PlayerRegistrationPdfExporter
{
    private const TEMPLATES = [
        'registration' => 'V01- BORANG PENDAFTARAN INDIVIDU SUKOV ZON MELAKA DAN NEGERI SEMBILAN.docx',
        'health' => 'BORANG PERAKUAN KESIHATAN SUKOV.docx',
        'recording' => 'BORANG AKUAN RAKAMAN UNTUK SUKOV.docx',
    ];

    /**
     * @return array{path: string, filename: string}
     */
    public function generate(Pasukan $team, string $formType): array
    {
        $templateName = self::TEMPLATES[$formType]
            ?? throw new InvalidArgumentException('Unsupported player form.');

        $players = $team->pemain()->orderBy('nama')->get();

        if ($players->isEmpty()) {
            throw new RuntimeException(
                __('There are no players to export.')
            );
        }

        // Check the original once, so a broken template is reported separately.
        $this->assertReadableDocx(
            resource_path('templates/forms/'.$templateName),
            'Templat asal'
        );

        $workingDirectory = sys_get_temp_dir()
            .DIRECTORY_SEPARATOR
            .'kickhub-player-export-'
            .Str::uuid();

        if (! File::makeDirectory($workingDirectory, 0700, true)) {
            throw new RuntimeException(
                __('The player registration export directory could not be created.')
            );
        }

        $failed = false;

        $retainFailure = app()->environment('local')
            && (bool) config('app.debug');

        try {
            $mergedPdfPath = $workingDirectory
                .DIRECTORY_SEPARATOR
                .'players-form.pdf';

            $mergedPdf = new Fpdi;

            foreach ($players as $player) {
                $photoPath = $formType === 'registration'
                    ? $this->playerPhotoPath($player, $workingDirectory)
                    : null;

                // Short internal names simplify diagnostics.
                $docxPath = $workingDirectory
                    .DIRECTORY_SEPARATOR
                    .'player-'
                    .$player->id
                    .'-'
                    .$formType
                    .'.docx';

                $this->fillTemplate(
                    $templateName,
                    $docxPath,
                    $formType,
                    $player,
                    $team,
                    $photoPath
                );

                $profileDirectory = $workingDirectory
                    .DIRECTORY_SEPARATOR
                    .'profile-'
                    .$player->id;

                $pdfPath = $this->convertToPdf(
                    $docxPath,
                    $workingDirectory,
                    $profileDirectory
                );

                $pageCount = $mergedPdf->setSourceFile($pdfPath);

                for ($pageNumber = 1; $pageNumber <= $pageCount; $pageNumber++) {
                    $page = $mergedPdf->importPage($pageNumber);

                    $pageSize = $mergedPdf->getTemplateSize($page);

                    $mergedPdf->AddPage(
                        $pageSize['orientation'],
                        [$pageSize['width'], $pageSize['height']]
                    );

                    $mergedPdf->useTemplate($page);
                }
            }

            $mergedPdf->Output('F', $mergedPdfPath);

            $downloadPath = sys_get_temp_dir()
                .DIRECTORY_SEPARATOR
                .'kickhub-player-form-'
                .Str::uuid()
                .'.pdf';

            if (! File::move($mergedPdfPath, $downloadPath)) {
                throw new RuntimeException(
                    __('The player form PDF could not be prepared for download.')
                );
            }

            return [
                'path' => $downloadPath,
                'filename' => pathinfo(
                    $templateName,
                    PATHINFO_FILENAME
                ).'.pdf',
            ];
        } catch (Throwable $exception) {
            $failed = true;

            Log::error('KickHub player form export failed.', [
                'form_type' => $formType,
                'working_directory' => $workingDirectory,
                'retained_for_local_debug' => $retainFailure,
                'exception_type' => get_class($exception),
                'message' => $exception->getMessage(),
            ]);

            if ($retainFailure) {
                throw new RuntimeException(
                    $exception->getMessage()
                        .' Folder debug: '
                        .$workingDirectory,
                    0,
                    $exception
                );
            }

            throw $exception;
        } finally {
            // Release PDF readers before deleting files, including on Windows.
            if (isset($mergedPdf)) {
                $mergedPdf->cleanUp();
            }

            // Failed documents are retained only on a local debug installation.
            if (! $failed || ! $retainFailure) {
                File::deleteDirectory($workingDirectory);
            }
        }
    }

    private function fillTemplate(
        string $templateName,
        string $destination,
        string $formType,
        Pemain $player,
        Pasukan $team,
        ?string $photoPath,
    ): void {
        $templatePath = resource_path(
            'templates/forms/'.$templateName
        );

        if (! is_file($templatePath) || ! is_readable($templatePath)) {
            throw new RuntimeException(
                __('The selected form template is missing or unreadable.')
            );
        }

        $template = new TemplateProcessor($templatePath);

        $values = match ($formType) {
            'registration' => [
                'nama' => (string) $player->nama,
                'no_ic' => (string) $player->no_ic,
            ],
            'health' => [
                'no_ic' => (string) $player->no_ic,
                'nama' => (string) $player->nama,
                'umur' => (string) ($player->umur ?? ''),
                'nama_pasukan' => (string) $team->nama_pasukan,
            ],
            'recording' => [],
        };

        $expectedVariables = $formType === 'registration'
            ? [...array_keys($values), 'gambar']
            : array_keys($values);

        $templateVariables = $template->getVariables();

        $missingVariables = array_diff(
            $expectedVariables,
            $templateVariables
        );

        $unexpectedVariables = array_diff(
            $templateVariables,
            $expectedVariables
        );

        if ($missingVariables !== [] || $unexpectedVariables !== []) {
            throw new RuntimeException(
                'Medan templat tidak sepadan. Hilang: '
                    .(implode(', ', $missingVariables) ?: '-')
                    .'; tidak disokong: '
                    .(implode(', ', $unexpectedVariables) ?: '-')
                    .'.'
            );
        }

        // Values above are plain text. Let PHPWord escape them exactly once.
        $previousEscaping = Settings::isOutputEscapingEnabled();

        Settings::setOutputEscapingEnabled(true);

        try {
            $template->setValues($values);

            if ($formType === 'registration') {
                if ($photoPath === null) {
                    $template->setValue('gambar', '');
                } else {
                    $template->setImageValue('gambar', [
                        'path' => $photoPath,
                        'width' => 120,
                        'height' => 150,
                        'ratio' => true,
                    ]);
                }
            }

            $template->saveAs($destination);
        } finally {
            Settings::setOutputEscapingEnabled($previousEscaping);
        }
    }

    private function playerPhotoPath(
        Pemain $player,
        string $workingDirectory
    ): ?string {
        if (blank($player->gambar)) {
            return null;
        }

        if (! Str::startsWith(
            $player->gambar,
            'storage/rosters/players/'
        )) {
            throw new RuntimeException(
                __('The player profile photo path is invalid.')
            );
        }

        $relativePath = Str::after(
            $player->gambar,
            'storage/'
        );

        $filename = Str::after(
            $relativePath,
            'rosters/players/'
        );

        if (
            $filename === ''
            || str_contains($filename, '/')
            || str_contains($filename, '\\')
        ) {
            throw new RuntimeException(
                __('The player profile photo path is invalid.')
            );
        }

        $disk = Storage::disk('public');

        if (! $disk->exists($relativePath)) {
            throw new RuntimeException(
                __('A player profile photo could not be found.')
            );
        }

        $photoPath = $disk->path($relativePath);

        $extension = strtolower(
            pathinfo($photoPath, PATHINFO_EXTENSION)
        );

        if (in_array($extension, ['jpg', 'jpeg', 'png'], true)) {
            return $photoPath;
        }

        if ($extension !== 'webp') {
            throw new RuntimeException(
                __('Player profile photos must be JPG, PNG, or WebP.')
            );
        }

        $binary = $this->libreOfficeBinary();

        $photoOutputDirectory = $workingDirectory
            .DIRECTORY_SEPARATOR
            .'photo-'
            .$player->id;

        if (! File::makeDirectory($photoOutputDirectory, 0700, true)) {
            throw new RuntimeException(
                __('The player profile photo conversion directory could not be created.')
            );
        }

        $profileDirectory = $photoOutputDirectory
            .DIRECTORY_SEPARATOR
            .'profile';

        if (! File::makeDirectory($profileDirectory, 0700, true)) {
            throw new RuntimeException(
                __('The LibreOffice profile directory could not be created.')
            );
        }

        Process::timeout(120)->run([
            $binary,
            '-env:UserInstallation='.$this->fileUrl($profileDirectory),
            '--headless',
            '--convert-to',
            'png',
            '--outdir',
            $photoOutputDirectory,
            $photoPath,
        ])->throw();

        $convertedPath = $photoOutputDirectory
            .DIRECTORY_SEPARATOR
            .pathinfo($photoPath, PATHINFO_FILENAME)
            .'.png';

        if (! is_file($convertedPath)) {
            throw new RuntimeException(
                __('LibreOffice did not convert the player profile photo.')
            );
        }

        return $convertedPath;
    }

    /**
     * Check basic package and XML integrity, not the complete OOXML schema.
     */
    private function assertReadableDocx(
        string $path,
        string $label
    ): void {
        clearstatcache(true, $path);

        if (! is_file($path) || ! is_readable($path)) {
            throw new RuntimeException(
                $label.' tidak wujud atau tidak boleh dibaca: '.$path
            );
        }

        $size = filesize($path);

        if ($size === false || $size === 0) {
            throw new RuntimeException(
                $label.' kosong atau saiz fail tidak boleh dibaca: '.$path
            );
        }

        if (
            ! class_exists(ZipArchive::class)
            || ! class_exists(DOMDocument::class)
        ) {
            throw new RuntimeException(
                'Pemeriksaan DOCX memerlukan PHP extension zip dan dom.'
            );
        }

        $zip = new ZipArchive;

        $status = $zip->open(
            $path,
            ZipArchive::RDONLY | ZipArchive::CHECKCONS
        );

        if ($status !== true) {
            throw new RuntimeException(
                $label
                    .' bukan arkib DOCX/ZIP yang boleh dibaca (kod '
                    .$status
                    .'): '
                    .$path
            );
        }

        $previousErrors = libxml_use_internal_errors(true);

        try {
            $requiredParts = [
                '[Content_Types].xml',
                '_rels/.rels',
                'word/document.xml',
            ];

            foreach ($requiredParts as $requiredPart) {
                if ($zip->locateName($requiredPart) === false) {
                    throw new RuntimeException(
                        $label
                            .' kehilangan komponen '
                            .$requiredPart
                            .': '
                            .$path
                    );
                }
            }

            for ($index = 0; $index < $zip->numFiles; $index++) {
                $part = $zip->getNameIndex($index);

                if ($part === false) {
                    throw new RuntimeException(
                        $label
                            .' mempunyai senarai komponen ZIP yang tidak boleh dibaca.'
                    );
                }

                $lowerPart = strtolower($part);

                if (
                    ! str_ends_with($lowerPart, '.xml')
                    && ! str_ends_with($lowerPart, '.rels')
                ) {
                    continue;
                }

                $xml = $zip->getFromIndex($index);

                if ($xml === false || $xml === '') {
                    throw new RuntimeException(
                        $label
                            .' mempunyai komponen kosong atau tidak boleh dibaca: '
                            .$part
                    );
                }

                libxml_clear_errors();

                $document = new DOMDocument;
                $document->resolveExternals = false;
                $document->substituteEntities = false;

                if (! $document->loadXML($xml, LIBXML_NONET)) {
                    $error = libxml_get_last_error();

                    $location = $error === false
                        ? ''
                        : ' pada baris '
                            .$error->line
                            .', lajur '
                            .$error->column;

                    // Do not include XML contents or player details in errors/logs.
                    throw new RuntimeException(
                        $label
                            .' mempunyai XML tidak sah dalam '
                            .$part
                            .$location
                            .': '
                            .$path
                    );
                }
            }
        } finally {
            $zip->close();

            libxml_clear_errors();

            libxml_use_internal_errors($previousErrors);
        }
    }

    private function convertToPdf(
    string $docxPath,
    string $outputDirectory,
    string $profileDirectory
): string {
    $this->assertReadableDocx(
        $docxPath,
        'DOCX pemain'
    );

    // Folder khas untuk proses conversion
    $conversionDirectory = $outputDirectory
        . DIRECTORY_SEPARATOR
        . 'conversion-'
        . Str::uuid();

    if (! File::makeDirectory($conversionDirectory, 0700, true)) {
        throw new RuntimeException(
            'Gagal mencipta folder conversion.'
        );
    }

    $sourceCopy = $conversionDirectory
        . DIRECTORY_SEPARATOR
        . 'document.docx';

    if (! File::copy($docxPath, $sourceCopy)) {
        throw new RuntimeException(
            'Gagal menyalin DOCX untuk conversion.'
        );
    }

    // Pastikan salinan DOCX lengkap
    $this->assertReadableDocx(
        $sourceCopy,
        'Salinan DOCX pemain'
    );

    $conversionProfile = $conversionDirectory
        . DIRECTORY_SEPARATOR
        . 'lo-profile';

    if (! File::makeDirectory($conversionProfile, 0700, true)) {
        throw new RuntimeException(
            'Gagal mencipta profil LibreOffice.'
        );
    }

    $binary = $this->libreOfficeBinary();

    $command = [
        $binary,
        '-env:UserInstallation=' . $this->fileUrl($conversionProfile),
        '--headless',
        '--norestore',
        '--convert-to',
        'pdf:writer_pdf_Export',
        '--outdir',
        $conversionDirectory,
        $sourceCopy,
    ];

    $result = Process::timeout(120)->run($command);

    $convertedPdf = $conversionDirectory
        . DIRECTORY_SEPARATOR
        . 'document.pdf';

    if ($result->failed() || ! is_file($convertedPdf)) {
        Log::error('KickHub LibreOffice PDF conversion failed.', [
            'exit_code' => $result->exitCode(),
            'stdout' => $result->output(),
            'stderr' => $result->errorOutput(),
            'source' => $sourceCopy,
            'profile' => $conversionProfile,
        ]);

        throw new RuntimeException(
            'LibreOffice masih gagal menukar DOCX kepada PDF. '
            . 'Exit code: '
            . $result->exitCode()
            . '. Error: '
            . trim($result->errorOutput())
        );
    }

    $finalPdf = $outputDirectory
        . DIRECTORY_SEPARATOR
        . pathinfo($docxPath, PATHINFO_FILENAME)
        . '.pdf';

    if (! File::copy($convertedPdf, $finalPdf)) {
        throw new RuntimeException(
            'Gagal menyalin PDF yang telah dijana.'
        );
    }

    return $finalPdf;
}

    private function libreOfficeBinary(): string
    {
        $binary = config('services.libreoffice.binary');

        if (! is_string($binary) || trim($binary) === '') {
            throw new RuntimeException(
                __('The LibreOffice executable is not configured.')
            );
        }

        return $binary;
    }

    private function fileUrl(string $path): string
    {
        $normalizedPath = str_replace('\\', '/', $path);

        $encodedPath = str_ireplace(
            ['%2F', '%3A'],
            ['/', ':'],
            rawurlencode($normalizedPath)
        );

        return PHP_OS_FAMILY === 'Windows'
            ? 'file:///'.$encodedPath
            : 'file://'.$encodedPath;
    }
}