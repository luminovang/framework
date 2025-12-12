<?php 
declare(strict_types=1);
/**
 * Luminova Framework File Uploaded Object.
 *
 * @package Luminova
 * @author Ujah Chigozie Peter
 * @copyright (c) Nanoblock Technology Ltd
 * @license See LICENSE file
 * @link https://luminova.ng
 */
namespace Luminova\Http;

use \Throwable;
use Luminova\Runtime;
use Luminova\Http\Uploader;
use Luminova\Http\Message\Stream;
use \Psr\Http\Message\StreamInterface;
use Luminova\Components\Media\ImageInfo;
use \Psr\Http\Message\UploadedFileInterface;
use Luminova\Http\Config\UploadedFileConfig;
use Luminova\Utility\{Converter, Mime, Encoder, Validator};
use Luminova\Interface\{ArrayableInterface, LazyObjectInterface};
use Luminova\Exceptions\{RuntimeException, InvalidArgumentException};

/**
 * @see https://luminova.ng/docs/0.0.0/http-request-handling/uploaded-file-object
 */
class File implements UploadedFileInterface, LazyObjectInterface, ArrayableInterface
{
    /**
     * Upload error file has not size.
     * 
     * @var int UPLOAD_ERR_NO_SIZE
     */
    public final const UPLOAD_ERR_NO_SIZE = 9;

    /**
     * Upload error file minimum allowed size.
     * 
     * @var int UPLOAD_ERR_MIN_SIZE
     */
    public final const UPLOAD_ERR_MIN_SIZE = 10;

    /**
     * Upload error no temp file or data.
     * 
     * @var int UPLOAD_ERR_NO_FILE_DATA
     */
    public final const UPLOAD_ERR_NO_FILE_DATA = 11;

    /**
     * Upload error no skip existing file.
     * 
     * @var int UPLOAD_ERR_SKIPPED
     */
    public final const UPLOAD_ERR_SKIPPED = 12;

    /**
     * Keep the existing file and save the new one with a random prefix.
     *
     * @var string IF_EXIST_RETAIN
     */
    public final const IF_EXIST_RETAIN = 'retain';

    /**
     * Rename the existing file with a random prefix and save the new one.
     *
     * @var string IF_EXIST_RENAME
     */
    public final const IF_EXIST_RENAME = 'rename';

    /**
     * Overwrite the existing file if it already exists.
     *
     * @var string IF_EXIST_OVERWRITE
     */
    public final const IF_EXIST_OVERWRITE = 'overwrite';

    /**
     * Skip the upload if the file already exists.
     *
     * @var string IF_EXIST_SKIP
     */
    public final const IF_EXIST_SKIP = 'skip';

    /**
     * validation message.
     *
     * @var string|null $message
     */
    protected ?string $message = null;

    /**
     * The extracted Mime from file path or binary data.
     *
     * @var string|null $mime
     */
    protected ?string $mime = null;

    /**
     * File upload configurations.
     *
     * @var UploadedFileConfig|null $config
     */
    protected ?UploadedFileConfig $config = null;

    /**
     * Is content binary data.
     *
     * @var bool|null $isBin
     */
    private ?bool $isBin = null;

    /**
     * Is content base64 encoded.
     *
     * @var bool|null $isBase64
     */
    private ?bool $isBase64 = null;

    /**
     * File upload status.
     * 
     * @var bool $uploaded
     */
    private bool $uploaded = false;

    /**
     * Cached imageInfo object (if it's an image).
     *
     * @var ImageInfo|null $imageInfo
     */
    private ?ImageInfo $imageInfo = null;

    /**
     * Undocumented variable
     *
     * @var bool
     */
    private bool $isValidated = false;

    /**
     * Constructs a File object for handling uploaded file data.
     *
     * @param int $index The index of the file in the uploaded file array, typically representing the position in a multi-file upload scenario.
     * @param string|null $name The original name of the uploaded file (e.g., `document.pdf`).
     * @param string|null $type The MIME type of the file, detected during upload (e.g., `image/jpeg`, `application/pdf`).
     * @param int $size The size of the uploaded file in bytes.
     * @param string|null $extension The file extension (e.g., `jpg`, `png`, `pdf`).
     * @param string|null $temp The temporary file path where the uploaded file is stored on the server.
     * @param int $error The error code associated with the file upload (default: `UPLOAD_ERR_NO_FILE`).
     * @param Stream<StreamInterface>|string|null $content The file's content in string format, typically used when the file data is stored directly in memory as an alternative to using the `temp`.
     * @param bool $isBlob Indicates whether the uploaded file is handled as a binary large object (BLOB), which is commonly used for in-memory file storage (default: `false`).
     * 
     * @throws InvalidArgumentException If neither `temp` nor `content` is provided.
     */
    public function __construct(
        protected int $index = 0,
        protected ?string $name = null,
        protected ?string $type = null,
        protected int $size = 0,
        protected ?string $extension = null,
        protected ?string $temp = null,
        protected int $error = UPLOAD_ERR_NO_FILE,
        protected StreamInterface|string|null $content = null,
        protected bool $isBlob = false
    ) 
    {
        if($this->temp === null && $this->content === null){
            throw new InvalidArgumentException(
                'Either temp file path or content must be provided for the uploaded file.'
            );
        }

        if($this->name !== null){
            $this->name = basename($this->name);
        }

        $this->uploaded = false;
        $this->message = null;
    }

    /**
     * Create a new uploaded file instance from an associative array.
     *
     * This method builds a file object using a structured array,
     * typically coming from a normalized $_FILES entry or a custom
     * file payload (e.g., API upload, blob upload, or internal mapping).
     *
     * Supported array keys:
     *
     * - index (int)          : File index in a multi-upload context. Default 0.
     * - name (string|null)   : Original file name.
     * - type (string|null)   : MIME type of the file.
     * - size (int)           : File size in bytes. Default 0.
     * - extension (string|null) : File extension (without dot).
     * - temp (string|null)   : Temporary file path on the server.
     * - error (int)          : PHP upload error code. Default UPLOAD_ERR_NO_FILE.
     * - content (StreamInterface|string|null): Raw file content (used when not uploaded via HTTP).
     * - isBlob (bool)        : Whether the file was created from binary/blob data.
     *
     * Missing keys are automatically filled with safe default values.
     *
     * @param array{
     *     index?: int,
     *     name?: string|null,
     *     type?: string|null,
     *     size?: int,
     *     extension?: string|null,
     *     temp?: string|null,
     *     error?: int,
     *     content?: StreamInterface|string|null,
     *     isBlob?: bool
     * } $file File data map.
     *
     * @return static Returns a new uploaded file instance.
     * @throws InvalidArgumentException If neither `temp` nor `content` is provided.
     */
    public static function fromArray(array $file): static
    {
        return new static(
            index: $file['index'] ?? 0,
            name: $file['name'] ?? null,
            type: $file['type'] ?? null,
            size: $file['size'] ?? 0,
            extension: $file['extension'] ?? null,
            temp: $file['temp'] ?? null,
            error: $file['error'] ?? UPLOAD_ERR_NO_FILE,
            content: $file['content'] ?? null,
            isBlob: $file['isBlob'] ?? false,
        );
    }

    /**
     * Magic getter method to access file properties.
     *
     * @param string $key The property to get.
     * 
     * @return mixed Return the value of the property.
     */
    public function __get(string $key): mixed
    {
        return $this->{$key} ?? null;
    }

    /**
     * Retrieve the filename sent by the client.
     *
     * {@inheritDoc}
     * @see self::getFilename()
     */
    public function getClientFilename(): ?string
    {
        return $this->name;
    }
    
    /**
     * Retrieve the media type sent by the client.
     *
     * {@inheritDoc}
     * @see self::getType()
     */
    public function getClientMediaType(): ?string
    {
        return $this->type;
    }

    /**
     * Retrieve a stream representing the uploaded file.
     *
     * {@inheritDoc}
     */
    public function getStream(): StreamInterface
    {
        if ($this->uploaded) {
            throw new RuntimeException(
                'Cannot retrieve stream: file has already been uploaded.'
            );
        }

        if($this->isStream()){
            return $this->content;
        }

        if ($this->temp) {
            $resource = fopen($this->temp, 'rb');

            if ($resource === false) {
                throw new RuntimeException("Failed to open file stream: {$this->temp}");
            }

            $this->content = new Stream($resource);
            $this->content->setReadOnly(true);

            return $this->content;
        }

        $body = (string) ($this->content ?? '');
        $this->content = null;

        return $this->content = Stream::fromString(
            $body, 
            readOnly: true
        );
    }

    /**
     * Gets the index of the file.
     *
     * @return int Return the index of the file.
     */
    public function getIndex(): int
    {
        return $this->index;
    }

    /**
     * Gets the name of the file.
     *
     * @return string|null Return the name of the file.
     * @see self::getClientFilename()
     */
    public function getFilename(): ?string
    {
        return $this->name;
    }

    /**
     * Gets the name of the file.
     *
     * @return string|null Return the name of the file.
     */
    public function getName(): ?string
    {
        return $this->name;
    }

    /**
     * Gets the size of the file in bytes.
     *
     * @return int Return the size of the file in bytes.
     */
    public function getSize(): int
    {
        return $this->size;
    }

    /**
     * Gets the image information of the file if it's an image.
     *
     * @return ImageInfo|null Return an ImageInfo object containing the dimensions and metadata of the image, 
     *          or null if the file is not an image or dimensions cannot be determined.
     */
    public function getImageInfo(): ?ImageInfo
    {
        $source = $this->temp ?? $this->getContent() ?? null;

        if(!$source){
            return null;
        }

        try {
            return $this->imageInfo ??= ImageInfo::from($source);
        } catch (Throwable) {
            return null;
        } finally {
            $source = null;
        }
    }

    /**
     * Gets the MIME type of the file.
     *
     * @return string|null Return the MIME type of the file.
     * 
     * Alias of {@see getType()}.
     */
    public function getMime(): ?string
    {
        return $this->getType();
    }

    /**
     * Detect and cache the MIME type from a temporary file or raw binary content.
     * 
     * Useful for cases where the file is uploaded as (`BLOB`), typically, 
     * the MIME type may default to 'application/octet-stream'.
     *
     * This method will:
     * 
     * 1. If a temp file path ($file->temp) is set, use it for detection.
     * 2. Otherwise, fall back to raw binary data ($file->content).
     * 3. Cache the result in $file->mime and return it.
     *
     * @return string|null return the detected MIME type (e.g., "image/png"), 
     *          or null if no source is available or detection fails.
     * @since 3.5.4
     */
    public function getMimeFromFile(): ?string
    {
        if($this->mime !== null || ($this->temp === null && $this->content === null)){
            return $this->mime;
        }

        return $this->mime = Mime::guess($this->temp ?? $this->getContent() ?? '');
    }

    /**
     * Gets the MIME type of the file.
     *
     * @return string|null Return the MIME type of the file.
     * @see self::getClientMediaType()
     */
    public function getType(): ?string
    {
        return $this->type;
    }

    /**
     * Gets the file extension.
     *
     * @return string|null Return the file extension.
     */
    public function getExtension(): ?string
    {
        return $this->extension;
    }

    /**
     * Gets the temporary file path.
     *
     * @return string|null Return the temporary file path.
     */
    public function getTemp(): ?string
    {
        return $this->temp;
    }

    /**
     * Gets the file raw binary string content.
     *
     * @return string|null Return the file content or null.
     */
    public function getContent(): ?string
    {
        return $this->content ? (string) $this->content : null;
    }

    /**
     * Gets the upload error code of the file.
     *
     * @return int Return the error code of the file upload.
     */
    public function getError(): int
    {
        return $this->error;
    }

    /**
     * Gets the validation and upload message.
     *
     * @return string|null Return the validation error or upload message.
     */
    public function getMessage(): ?string
    {
        return $this->message;
    }

    /**
     * Gets the file upload configurations.
     *
     * > **Note:** 
     * > The property value maybe be null if not configured.
     *
     * @return UploadedFileConfig Returns instance of upload configuration.
     * 
     * @example - Example:
     * 
     * ```php
     * $config = $file->getConfig();
     * 
     * // Upload path
     * echo $config->uploadPath;
     * 
     * // Custom data
     * var_dump($config->data);
     * ```
     */
    public function getConfig(): UploadedFileConfig
    {
        if($this->config instanceof UploadedFileConfig){
            return $this->config;
        }

        return $this->config = new UploadedFileConfig();
    }

    /**
     * Determines if the file is uploaded as a BLOB (Binary Large Object).
     * 
     * This method checks whether the file was uploaded as a BLOB, 
     * typically used for large file uploads or when the file's content is handled directly in binary form.
     *
     * @return bool Returns true if the file is a BLOB, otherwise false.
     */
    public function isBlob(): bool
    {
        return $this->isBlob;
    }

    /**
     * Determines if the uploaded content string is likely a binary based on the presence of non-printable characters.
     * 
     * @return bool Return true if it's a binary, false otherwise.
     */
    public function isBinary(): bool
    {
        if($this->isBin !== null){
            return $this->isBin;
        }

        return $this->isBin = $this->content !== null
            && Validator::isBinary($this->getContent());
    }

    /**
     * Determines if the uploaded content string is likely to be Base64-encoded.
     * 
     * @return bool Returns true if the content is likely to be Base64-encoded, false otherwise.
     * 
     * @example - Setting base64 strict validation:
     * 
     * If true, base64_decode() will return false on invalid characters.
     * 
     * ```php
     * $file->setConfig([
     *      'base64_strict' => true
     * ]);
     * ```
     */
    public function isBase64Encoded(): bool
    {
        if($this->isBase64 !== null){
            return $this->isBase64;
        }

        return $this->isBase64 = ($this->content === null) 
            ? false 
            : Encoder::isBase64Encoded(
                $this->getContent(), 
                (!$this->config instanceof UploadedFileConfig) 
                    ? false 
                    : ($this->config->base64StrictDecode ?? false)
            );
    }

    /**
     * Validates the uploaded file and return error status.
     * 
     * This method executes file validation checks against the defined configuration rules 
     * and verify if an error occurred during the file upload process.
     * 
     * - Checks if upload completed without PHP errors.
     * - Checks for non-zero size and temporary file/content availability.
     * - Validates against maximum/minimum file size constraints.
     * - Verifies the file extension against allowed types (if defined).
     *
     * If a validation rule fails, an appropriate error code and message can be accessed 
     * via {@see self::getMessage()}.
     *
     * @return bool Returns true if an error occurred; false otherwise.
     * 
     * @see self::validate()
     * @see self::getError()
     * @see self::getMessage()
     */
    public function hasError(): bool
    {
        if(!$this->isValidated){
            $this->validate();
        }

        return $this->error !== UPLOAD_ERR_OK 
            && $this->error !== UPLOAD_ERR_PARTIAL;
    }

    /**
     * Checks if file was uploaded successfully.
     *
     * @return bool Returns true if file was uploaded, false otherwise.
     */
    public function isUploaded(): bool
    {
        return $this->uploaded;
    }

    /**
     * Checks if file content is stream.
     *
     * @return bool Returns true if file is stream, false otherwise.
     */
    public function isStream(): bool 
    {
        return ($this->content instanceof StreamInterface);
    }

    /**
     * Set the file name, optionally updating its extension.
     *
     * The directory path is removed from the provided name.
     *
     * @param string $name The new file name.
     * @param bool $replaceExtension Whether to update the extension from the
     *                               provided name, defaults to true.
     *
     * @return self Returns the current file instance.
     *
     * @throws InvalidArgumentException If the file name is empty.
     * @throws RuntimeException If extension replacement is enabled and the
     *                          file name has no extension.
     * 
     * 
     * @see self::setFilename()
     * @see self::setExtension()
     */
    public function setName(string $name, bool $replaceExtension = true): self
    {
        $this->setFilename($name);

        if(!$replaceExtension){
            return $this;
        }

        $extension = pathinfo($this->name, PATHINFO_EXTENSION);

        if ($extension === '') {
            throw new RuntimeException(
               'Filename must include a file extension.'
            );
        }

        $this->extension = strtolower($extension);
        return $this;
    }

    /**
     * Set a new filename.
     *
     * The directory path is removed from the provided name.
     *
     * @param string $filename The new file name (e.g, `image.png`).
     *
     * @return self Returns the current file instance.
     * @throws InvalidArgumentException If the file name is empty.
     * 
     * @see self::setExtension()
     */
    public function setFilename(string $filename): self
    {
        $filename = trim($filename);

        if ($filename === '') {
            throw new InvalidArgumentException(
                'Filename cannot be empty.'
            );
        }

        $this->name = basename($filename);
        return $this;
    }

    /**
     * Set the file extension.
     *
     * Leading dots are removed, and the extension is converted to lowercase.
     *
     * @param string $extension The new file extension.
     *
     * @return self Returns the current file instance.
     *
     * @throws InvalidArgumentException If the extension is empty after
     *                                  removing leading dots.
     * 
     * @see self::setFilename()
     */
    public function setExtension(string $extension): self
    {
        $extension = ltrim($extension, '.');

        if ($extension === '') {
            throw new InvalidArgumentException(
                 'File extension cannot be empty.'
            );
        }

        $this->extension = strtolower($extension);
        return $this;
    }

    /**
     * Configure file upload behavior and restrictions.
     *
     * Applies upload rules such as size limits, allowed file types,
     * storage location, and post-upload handling. The configuration
     * can be provided as a `UploadedFileConfig` instance or an associative array.
     *
     * @param UploadedFileConfig|array{
     *      upload_path: string,
     *      max_size?: int,
     *      min_size?: int,
     *      allowed_types?: string|string[],
     *      chunk_length?: int,
     *      if_existed?: string,
     *      symlink?: string,
     *      data?: mixed,
     *      base64_strict?: bool
     * } $config Upload configuration options.
     *
     * @return self Return instance of file object.
     * @throws RuntimeException If the upload path is invalid or points to a file.
     * @see UploadedFileConfig
     *
     * **Supported configuration options:**
     *
     * - `upload_path`   (string)  Destination directory for uploaded files.
     * - `max_size`      (int)     Maximum allowed file size in bytes.
     * - `min_size`      (int)     Minimum allowed file size in bytes.
     * - `allowed_types` (string|string[]) Allowed file extensions or a pipe-separated extensions (e.g. `png|jpg|gif`).
     * - `chunk_length`  (int)     Chunk write size in bytes (default: 5 MB).
     * - `if_existed`    (string)  How to handle existing files
     *                            (e.g. `File::IF_EXIST_RENAME`, `File::IF_EXIST_OVERWRITE`).
     * - `symlink`       (string)  Optional path to create a symlink after upload completes.
     * - `data`          (mixed)   Custom application-specific data.
     * - `base64_strict` (bool)    If true, `base64_decode()` fails on invalid characters.
     *
     * @example - Using array Configuration:
     * 
     * ```php
     * $file->setConfig([
     *     'upload_path'    => '/writeable/uploads',
     *     'max_size'       => 5_000_000,
     *     'base64_strict'  => true,
     * ]);
     * ```
     * @example Using a Uploaded File eConfig object
     * 
     * ```php
     * use Luminova\Http\Config\UploadedFileConfig;
     * 
     * $config = UploadedFileConfig::fromArray([
     *     'uploadPath'   => '/writeable/uploads',
     *     'maxSize'      => 5_000_000,
     *     'allowedTypes' => ['jpg', 'png'],
     * ]);
     * ```
     *
     * ```php
     * use Luminova\Http\File;
     * use Luminova\Http\Config\UploadedFileConfig;
     *
     * $config = new UploadedFileConfig(
     *     uploadPath:      '/writeable/uploads/',
     *     maxSize:         5_000_000,
     *     allowedTypes:    ['jpg', 'png'],
     *     base64StrictDecode:    true
     * );
     *
     * $file = new File(...);
     * $file->setConfig($config);
     * ```
     */
    public function setConfig(UploadedFileConfig|array $config): self
    {
        $this->isValidated = false;
        $this->config = ($config instanceof UploadedFileConfig) 
            ? $config 
            : UploadedFileConfig::fromArray($config);

        if($this->config->base64StrictDecode !== null){
            $this->isBase64 = null;
        }

        return $this;
    }

    /**
     * Sets the file's error or feedback message and status code.
     * 
     * Commonly used by the `Luminova\Http\Uploader` class to provide
     * feedback on upload errors or processing issues.
     *
     * @param string $message The descriptive error or feedback message.
     * @param int $code The status code (e.g., `UPLOAD_ERR_*` or `File::UPLOAD_ERR_*`). 
     *              Defaults to `UPLOAD_ERR_CANT_WRITE`.
     * 
     * @return self Returns the current file instance.
     */
    public function setMessage(string $message, int $code = UPLOAD_ERR_CANT_WRITE): self 
    {
        $this->message = $message;
        $this->error = $code;
        $this->uploaded = UPLOAD_ERR_OK === $code;

        return $this;
    }

    /**
     * Clears all file-related data, resets configuration, and removes the temporary file if it exists.
     *
     * This method is typically called after processing or canceling an upload to ensure no 
     * temporary resources are left behind and the file object is safely reset.
     *
     * @return void
     */
    public function free(): void 
    {
        $this->message = null;
        $this->config = null;
        $this->content = null;
        $this->error = UPLOAD_ERR_NO_FILE;
        $this->isBlob = false;
        $this->mime = null;
        $this->uploaded = false;
        $this->isValidated = false;

        if ($this->temp && is_file($this->temp)) {
            @unlink($this->temp);
        }

        $this->temp = null;
    }

    /**
     * Move the uploaded file to a new location.
     * 
     * {@inheritdoc}
     * 
     * @return void
     * @see Uploader - For more advance upload methods.
     */
    public function moveTo(string $targetPath): void 
    {
        if($this->uploaded){
            throw new RuntimeException("File has already been moved or uploaded.");
        }

        if($targetPath === ''){
            throw new InvalidArgumentException("Target path cannot be empty.");
        }

        $this->uploaded = Uploader::move($this, $targetPath);
    }

    /**
     * Get array representation of uploaded file object.
     * 
     * This method creates an array from file-object properties into an associative array.
     *
     * @return array{
     *      index:int,
     *      name:?string,
     *      type:?string,
     *      size:int,
     *      extension:?string,
     *      temp:?string,
     *      error:int,
     *      content:StreamInterface|string|null,
     *      isBlob:bool,
     *      isStream:bool
     * } Returns an array of file upload.
     */
    public function toArray(): array
    {
        return [
            'index'     => $this->index,
            'name'      => $this->name,
            'type'      => $this->type,
            'size'      => $this->size,
            'extension' => $this->extension,
            'temp'      => $this->temp,
            'error'     => $this->error,
            'content'   => $this->content,
            'isBlob'    => $this->isBlob,
            'isStream'  => $this->isStream(),
        ];
    }

    /**
     * {@inheritdoc}
     */
    public function jsonSerialize(): mixed
    {
        return $this->toArray();
    }

    /**
     * {@inheritdoc}
     * 
     * @return array{
     *      index:int,
     *      name:?string,
     *      type:?string,
     *      size:int,
     *      extension:?string,
     *      temp:?string,
     *      error:int,
     *      content:StreamInterface|string|null,
     *      isBlob:bool,
     *      isStream:bool
     * }
     */
    public function __toArray(): array
    {
        return $this->toArray();
    }

    /**
     * Validates the uploaded file using configured rules such as file size, type, and upload status.
     *
     * This method performs a full validation and returns the current file instance.
     *
     * @return self Returns the current File instance.
     * 
     * @see self::hasError() To determine if validation failed.
     * @example - Validate a file:
     * 
     * ```php
     * if ($file->validate()->hasError()) {
     *     echo $file->getMessage();
     *     echo $file->getError();
     * }
     * ```
     */
    public function validate(): self 
    {
        try{
            if ($this->temp === null && $this->content === null) {
                $this->error = self::UPLOAD_ERR_NO_FILE_DATA;
                $this->message = sprintf(
                    'No file data received for "%s". Possible causes: ' .
                    'upload was interrupted, temporary file was deleted, ' .
                    'or file exceeded server limits.',
                    $this->name ?? 'unknown'
                );

                return $this;
            }

            if ($this->error !== UPLOAD_ERR_OK) {
                $this->message = $this->getErrorDetails($this->error);
                return $this;
            }

            if ($this->size === 0) {
                $this->error = self::UPLOAD_ERR_NO_SIZE;
                $this->message = sprintf(
                    'Uploaded file "%s" is empty (0 bytes). The file may be corrupted or incomplete.',
                    $this->name ?? 'unknown'
                );
                
                return $this;
            }

            if (
                $this->config instanceof UploadedFileConfig 
                && !$this->isPassedCustomValidation()
            ) {
                return $this;
            }

            $this->error = UPLOAD_ERR_OK;
            $this->message = sprintf(
                'File "%s" (%s, %d bytes) passed all validation checks.',
                $this->name ?? 'unknown',
                $this->mime ?? 'unknown type',
                $this->size
            );
            
            return $this;
        } finally {
            $this->isValidated = true;
        }
    }

    /**
     * @deprecated Use hasError() instead.
     * 
     * Checks if an error occurred during the file upload process.
     *
     * @return bool Returns true if an error occurred; false otherwise.
     */
    public function isError(): bool
    {
        return $this->error !== UPLOAD_ERR_OK 
            && $this->error !== UPLOAD_ERR_PARTIAL;
    }

    /**
     * @deprecated Use hasError() instead.
     * 
     * Validates the uploaded file with detailed error reporting.
     * 
     * This method executes file validation checks against 
     * the defined configuration rules.
     *
     * If a validation rule fails, an appropriate error code and message are set.
     *
     * @return bool Returns true if file is valid, false otherwise
     */
    public function valid(): bool
    {
        return $this->hasError();
    }

    /**
     * @deprecated Use getError() instead
     * 
     * Gets the upload file status code.
     *
     * @return int Return the status code of the file upload.
     */
    public function getCode(): int
    {
        return $this->error;
    }

    /**
     * Gets detailed error information for file upload errors with debugging support
     * 
     * @param int $code The UPLOAD_ERR_* error code.
     * 
     * @return string Detailed error message with troubleshooting information
     */
    private function getErrorDetails(int $code): string
    {
        $troubleshoot = '';
        $maxUpload = $maxPost = null;

        if ($code === UPLOAD_ERR_INI_SIZE || $code === UPLOAD_ERR_FORM_SIZE) {
            $maxUpload = Converter::toBytes(
                Runtime::tryGetIniValue('upload_max_filesize', '2M')
            );

            $maxPost = Converter::toBytes(
                Runtime::tryGetIniValue('post_max_size', '8M')
            );
        }
        
        $message = match($code) {
            UPLOAD_ERR_INI_SIZE => sprintf(
                'File exceeds server size limit (%s). ',
                Converter::toUnit($maxUpload, withName: true)
            ),
            UPLOAD_ERR_FORM_SIZE => sprintf(
                'File exceeds form size limit (%s). ',
                Converter::toUnit(min($maxUpload, $maxPost), withName: true)
            ),
            UPLOAD_ERR_PARTIAL    => 'File was only partially uploaded. ',
            UPLOAD_ERR_NO_FILE    => 'No file was selected or uploaded. ',
            UPLOAD_ERR_NO_TMP_DIR => 'Server is missing temporary upload folder. ',
            UPLOAD_ERR_CANT_WRITE => 'Server failed to save uploaded file to disk. ',
            UPLOAD_ERR_EXTENSION  => 'File upload blocked by server extension configuration. ',
            default => sprintf('Unknown upload error (code: %d). ', $code)
        };
        
        $troubleshoot = match($code) {
            UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE => sprintf(
                "Current limits: MaxUpload=%s, MaxPost=%s",
                Converter::toUnit($maxUpload, withName: true),
                Converter::toUnit($maxPost, withName: true)
            ),
            UPLOAD_ERR_PARTIAL    => 'This may indicate network problems during upload.',
            UPLOAD_ERR_NO_TMP_DIR => 'Contact server administrator to create upload_tmp_dir.',
            UPLOAD_ERR_CANT_WRITE => 'Check server disk space and permissions.',
            UPLOAD_ERR_EXTENSION  => 'Check PHP configuration for disabled file types.',
            default => 'Please check server error logs for more details.'
        };
        
        return $message . $troubleshoot;
    }

    /**
     * Custom validations based on file config.
     * 
     * @return bool Return true if passed, otherwise false.
     */
    private function isPassedCustomValidation(): bool 
    {
        if ($this->config->maxSize !== null && $this->size > $this->config->maxSize) {
            $this->error = UPLOAD_ERR_INI_SIZE;
            $this->message = sprintf(
                'File size: "%s" exceeds maximum limit. Maximum allowed size: %s',
                Converter::toUnit($this->size, withName: true),
                Converter::toUnit($this->config->maxSize, withName: true)
            );
            return false;
        }

        if ($this->config->minSize !== null && $this->size < $this->config->minSize) {
            $this->error = self::UPLOAD_ERR_MIN_SIZE;
            $this->message = sprintf(
                'File size: "%s" is too small. Minimum allowed size: %s.', 
                Converter::toUnit($this->size, withName: true),
                Converter::toUnit($this->config->minSize, withName: true)
            );
            return false;
        }

        if ($this->config->allowedTypes !== null && $this->config->allowedTypes) {
            $isArray = is_array($this->config->allowedTypes);
        
            $allowed = $isArray 
                ? $this->config->allowedTypes 
                : explode('|', strtolower($this->config->allowedTypes));
            
            if ($allowed !== [] && !in_array($this->extension, $allowed)) {
                $this->error = UPLOAD_ERR_EXTENSION;
                $this->message = sprintf(
                    'File type: "%s" is not supported. Allowed file types: [%s])', 
                    $this->extension ?? '',
                    $isArray 
                        ? implode(', ', $this->config->allowedTypes) 
                        : $this->config->allowedTypes
                );
                return false;
            }
        }

        return true;
    }
}