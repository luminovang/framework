<?php
declare(strict_types=1);
/**
 * Luminova Framework
 *
 * @package Luminova
 * @author Ujah Chigozie Peter
 * @copyright (c) Nanoblock Technology Ltd
 * @license See LICENSE file
 * @link https://luminova.ng
 */
namespace Luminova\Storage;

use \Phar;
use \PharData;
use \Exception;
use \ZipArchive;
use \DirectoryIterator;
use function Luminova\Funcs\make_dir;
use Luminova\Exceptions\{ErrorCode, FileException};

class Archive 
{
    /**
     * Creates a zip archive from a file or directory.
     *
     * If the $source is a file, it adds it as a single item to the archive.
     * If the $source is a directory, it adds all files within it.
     *
     * @param string $destination The path where the zip file will be created.
     * @param string $source The file or directory to be zipped.
     * @param array<int,string> $ignores Optional array list for files and directories to ignore while creating archives
     *                          (e.g, ['path/foo', '/bar/', 'foo.xml', '.bar']).
     * @param int  &$added A reference variable to count added files.
     * @param int &$skipped A reference variable to count ignored items and files that could not be added.
     *
     * @return bool Returns true if one or more files are added and the archive closes successfully.
     * @throws FileException If an error occurs during the zip process.
     */
    public static function zip(
        string $destination, 
        string $source, 
        array $ignores = [],
        int &$added = 0,
        int &$skipped = 0,
    ): bool
    {
        if (!file_exists($source)) {
            return false; 
        }

        try {
            self::ensureDirectory(dirname($destination));
            $zip = new ZipArchive();

            if ($zip->open($destination, ZipArchive::CREATE|ZipArchive::OVERWRITE) !== true) {
                return false;
            }

            [$added, $skipped] = is_file($source) 
                ? self::addItem(
                    $zip,
                    $source, 
                    '', 
                    $ignores
                )
                : self::addItems(
                    $zip,
                    $source, 
                    '', 
                    $ignores
                );
            
            if (!$zip->close()) {
                $added = 0;
                return false;
            }

            return $added > 0;
        } catch (Exception $e) {
            throw new FileException(
                $e->getMessage(), 
                $e->getCode(),  
                $e->getPrevious()
            );
        }
    }

    /**
     * Creates a .tar.gz archive from the specified origin (file or directory).
     *
     * @param string $destination The path where the .tar.gz file will be saved (without extension).
     * @param string $source The file or directory to be archived.
     * 
     * @return bool Returns true on success or false on failure.
     */
    public static function tarGz(string $destination, string $source): bool
    {
        if (!file_exists($source)) {
            return false; 
        }

        $destination = preg_replace('/(\.tar\.gz|\.tar)$/', '', $destination) . '.tar.gz';
        self::ensureDirectory(dirname($destination));

        $temporaryDirectory = Filesystem::createTempDir('archive');

        if ($temporaryDirectory === null) {
            return false;
        }

        $tarFile = $temporaryDirectory . '/archive.tar';
        $gzFile = $tarFile . '.gz';

        try {
            $phar = new PharData($tarFile);

            if (is_file($source)) {
                $phar->addFile($source, basename($source));
            } else {
                $phar->buildFromDirectory($source);
            }

            $compressed = $phar->compress(Phar::GZ);
            if ($compressed === null || !is_file($gzFile)) {
                return false;
            }

            unset($compressed, $phar);
            return rename($gzFile, $destination);
        } catch (Exception $e) {
            throw new FileException(
                $e->getMessage(),
                ($e->getCode() === 0) ? ErrorCode::FILESYSTEM_ERROR : $e->getCode(),
                $e
            );
        } finally {
            unset($compressed, $phar);
            
            if (is_file($gzFile)) {
                unlink($gzFile);
            }

            if (is_file($tarFile)) {
                unlink($tarFile);
            }

            rmdir($temporaryDirectory);
        }
    }

    /**
     * Ensure the directory exists; create if it doesn't.
     *
     * @param string $path The directory path to ensure.
     * @return void
     */
    private static function ensureDirectory(string $path): void 
    {
        if (!is_dir($path)) {
            make_dir($path);
        }
    }

    /**
     * Add a single file to the zip archive.
     *
     * @param ZipArchive $zip The open archive.
     * @param string $filepath The filepath to zip.
     * @param string $zipFolder The folder path inside the zip.
     * @param array $ignores Paths to ignore.
     * 
     * @return array{0:int,1:int} Returns the count of added and skipped items.
     */
    private static function addItem(
        ZipArchive $zip,
        string $filepath, 
        string $zipFolder,
        array $ignores
    ): array
    {
        $relativePath = $zipFolder 
            ? $zipFolder 
            : $zipFolder . '/' . basename($filepath);

        if (self::ignore($ignores, $relativePath)) {
            return [0, 1];
        }

        return $zip->addFile($filepath, ltrim($relativePath, '/')) 
            ? [1, 0] 
            : [0, 1];
    }

    /**
     * Recursively add files and directories to the zip archive.
     *
     * @param ZipArchive $zip The open archive.
     * @param string $folder The folder to zip.
     * @param string $zipFolder The folder path inside the zip.
     * @param array $ignores Paths to ignore.
     * 
     * @return array{0:int,1:int} Returns the count of added and skipped items.
     */
    private static function addItems(
        ZipArchive $zip,
        string $folder,
        string $zipFolder,
        array $ignores
    ): array 
    {
        $added = 0;
        $skipped = 0;

        if (!is_dir($folder)) {
            return [0, 0];
        }

        $iterator = new DirectoryIterator($folder);

        foreach ($iterator as $item) {
            if ($item->isDot()) {
                continue;
            }

            $name = $item->getFilename();
            $sourcePath = $item->getPathname();
            $relativePath = rtrim($zipFolder, TRIM_DS) . '/' . $name;

      
            if (self::ignore($ignores, $relativePath)) {
                $skipped++;
                continue;
            }

            if ($item->isDir()) {
                $zip->addEmptyDir(ltrim($relativePath, '/'));

                [$a, $s] = self::addItems(
                    $zip,
                    $sourcePath,
                    $relativePath,
                    $ignores
                );

                $added   += $a;
                $skipped += $s;
                continue;
            }

            [$a, $s] = self::addItem(
                $zip,
                $sourcePath,
                $relativePath,
                $ignores
            );

            $added   += $a;
            $skipped += $s;
        }

        return [$added, $skipped];
    }

    /**
     * Check if a path or filename should be ignored based on ignore patterns.
     *
     * @param string[] $ignores The patterns to ignore.
     * @param string $file The file path to check.
     * 
     * @return bool Returns true if the path matches any ignore pattern.
     */
    private static function ignore(array $ignores, string $file): bool
    {
        if ($ignores === []) {
            return false;
        }

        $fileName = basename($file);
        
        foreach ($ignores as $ignore) {
            if (
                fnmatch($ignore, self::normalize($file)) 
                || fnmatch(strtolower($ignore), strtolower(self::normalize($fileName)))
            ) {
                return true;
            }
        }
        return false;
    }

    /**
     * Normalize the path by trimming leading dots.
     *
     * @param string $path The path to normalize.
     * 
     * @return string Return the normalized path.
     */
    private static function normalize(string $path): string
    {
        return ltrim($path, '.');
    }
}
