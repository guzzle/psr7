<?php

declare(strict_types=1);

namespace GuzzleHttp\Tests\Psr7;

use GuzzleHttp\Psr7\FnStream;
use GuzzleHttp\Psr7\NoSeekStream;
use GuzzleHttp\Psr7\Stream;
use GuzzleHttp\Psr7\UploadedFile;
use PHPUnit\Framework\TestCase;
use ReflectionProperty;

/**
 * @covers \GuzzleHttp\Psr7\UploadedFile
 */
class UploadedFileTest extends TestCase
{
    /** @var list<string|false> */
    private array $cleanup;

    protected function setUp(): void
    {
        $this->cleanup = [];
    }

    protected function tearDown(): void
    {
        foreach ($this->cleanup as $file) {
            if (is_scalar($file) && file_exists($file)) {
                unlink($file);
            }
        }
    }

    public static function invalidStreams(): array
    {
        return [
            'null' => [null],
            'true' => [true],
            'false' => [false],
            'int' => [1],
            'float' => [1.1],
            'array' => [['filename']],
            'object' => [(object) ['filename']],
        ];
    }

    /**
     * @dataProvider invalidStreams
     *
     * @param mixed $streamOrFile
     */
    public function testRaisesExceptionOnInvalidStreamOrFile($streamOrFile): void
    {
        $this->expectException(\InvalidArgumentException::class);

        new UploadedFile($streamOrFile, 0, UPLOAD_ERR_OK);
    }

    public function testGetStreamReturnsOriginalStreamObject(): void
    {
        $stream = new Stream(fopen('php://temp', 'r'));
        $upload = new UploadedFile($stream, 0, UPLOAD_ERR_OK);

        self::assertSame($stream, $upload->getStream());
    }

    public function testGetStreamReturnsWrappedPhpStream(): void
    {
        $stream = fopen('php://temp', 'wb+');
        $upload = new UploadedFile($stream, 0, UPLOAD_ERR_OK);
        $uploadStream = $upload->getStream()->detach();

        self::assertSame($stream, $uploadStream);
    }

    public function testRejectsNegativeSize(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('Uploaded file size must be a non-negative integer or null');

        new UploadedFile('not ok', -1, UPLOAD_ERR_NO_FILE);
    }

    public function testGetStreamReturnsStreamForFile(): void
    {
        $this->cleanup[] = $stream = tempnam(sys_get_temp_dir(), 'stream_file');
        $upload = new UploadedFile($stream, 0, UPLOAD_ERR_OK);
        $uploadStream = $upload->getStream();
        $r = new ReflectionProperty($uploadStream, 'filename');

        if (PHP_VERSION_ID < 80100) {
            $r->setAccessible(true);
        }

        self::assertSame($stream, $r->getValue($uploadStream));
    }

    public function testSuccessful(): void
    {
        $stream = \GuzzleHttp\Psr7\Utils::streamFor('Foo bar!');
        $upload = new UploadedFile($stream, $stream->getSize(), UPLOAD_ERR_OK, 'filename.txt', 'text/plain');

        self::assertSame($stream->getSize(), $upload->getSize());
        self::assertSame('filename.txt', $upload->getClientFilename());
        self::assertSame('text/plain', $upload->getClientMediaType());

        $this->cleanup[] = $to = tempnam(sys_get_temp_dir(), 'successful');
        $upload->moveTo($to);
        self::assertFileExists($to);
        self::assertSame($stream->__toString(), file_get_contents($to));
    }

    public function testMoveRaisesExceptionForEmptyPath(): void
    {
        $stream = \GuzzleHttp\Psr7\Utils::streamFor('Foo bar!');
        $upload = new UploadedFile($stream, 0, UPLOAD_ERR_OK);

        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('path');
        $upload->moveTo('');
    }

    public function testMoveCannotBeCalledMoreThanOnce(): void
    {
        $stream = \GuzzleHttp\Psr7\Utils::streamFor('Foo bar!');
        $upload = new UploadedFile($stream, 0, UPLOAD_ERR_OK);

        $this->cleanup[] = $to = tempnam(sys_get_temp_dir(), 'diac');
        $upload->moveTo($to);
        self::assertFileExists($to);

        $this->expectException(\RuntimeException::class);
        $this->expectExceptionMessage('moved');
        $upload->moveTo($to);
    }

    public function testCannotRetrieveStreamAfterMove(): void
    {
        $stream = \GuzzleHttp\Psr7\Utils::streamFor('Foo bar!');
        $upload = new UploadedFile($stream, 0, UPLOAD_ERR_OK);

        $this->cleanup[] = $to = tempnam(sys_get_temp_dir(), 'diac');
        $upload->moveTo($to);
        self::assertFileExists($to);

        $this->expectException(\RuntimeException::class);
        $this->expectExceptionMessage('moved');
        $upload->getStream();
    }

    public static function nonOkErrorStatus(): iterable
    {
        return [
            'UPLOAD_ERR_INI_SIZE' => [UPLOAD_ERR_INI_SIZE],
            'UPLOAD_ERR_FORM_SIZE' => [UPLOAD_ERR_FORM_SIZE],
            'UPLOAD_ERR_PARTIAL' => [UPLOAD_ERR_PARTIAL],
            'UPLOAD_ERR_NO_FILE' => [UPLOAD_ERR_NO_FILE],
            'UPLOAD_ERR_NO_TMP_DIR' => [UPLOAD_ERR_NO_TMP_DIR],
            'UPLOAD_ERR_CANT_WRITE' => [UPLOAD_ERR_CANT_WRITE],
            'UPLOAD_ERR_EXTENSION' => [UPLOAD_ERR_EXTENSION],
        ];
    }

    /**
     * @dataProvider nonOkErrorStatus
     */
    public function testConstructorDoesNotRaiseExceptionForInvalidStreamWhenErrorStatusPresent(int $status): void
    {
        $uploadedFile = new UploadedFile('not ok', 0, $status);
        self::assertSame($status, $uploadedFile->getError());
    }

    /**
     * @dataProvider nonOkErrorStatus
     */
    public function testMoveToRaisesExceptionWhenErrorStatusPresent(int $status): void
    {
        $uploadedFile = new UploadedFile('not ok', 0, $status);
        $this->expectException(\RuntimeException::class);
        $this->expectExceptionMessage('upload error');
        $uploadedFile->moveTo(__DIR__.'/'.bin2hex(random_bytes(20)));
    }

    /**
     * @dataProvider nonOkErrorStatus
     */
    public function testGetStreamRaisesExceptionWhenErrorStatusPresent(int $status): void
    {
        $uploadedFile = new UploadedFile('not ok', 0, $status);
        $this->expectException(\RuntimeException::class);
        $this->expectExceptionMessage('upload error');
        $uploadedFile->getStream();
    }

    public function testMoveToCreatesStreamIfOnlyAFilenameWasProvided(): void
    {
        $this->cleanup[] = $from = tempnam(sys_get_temp_dir(), 'copy_from');
        $this->cleanup[] = $to = tempnam(sys_get_temp_dir(), 'copy_to');

        copy(__FILE__, $from);

        $uploadedFile = new UploadedFile($from, 100, UPLOAD_ERR_OK, basename($from), 'text/plain');
        $uploadedFile->moveTo($to);

        self::assertFileEquals(__FILE__, $to);
    }

    public function testMoveToMovesCompleteFileBackedUploadAfterReadingStream(): void
    {
        $this->cleanup[] = $from = tempnam(sys_get_temp_dir(), 'copy_from');
        $this->cleanup[] = $to = tempnam(sys_get_temp_dir(), 'copy_to');
        $contents = 'Foo bar!';

        file_put_contents($from, $contents);

        $uploadedFile = new UploadedFile($from, strlen($contents), UPLOAD_ERR_OK, basename($from), 'text/plain');
        self::assertSame('Foo', $uploadedFile->getStream()->read(3));

        $uploadedFile->moveTo($to);

        self::assertFileExists($to);
        self::assertSame($contents, file_get_contents($to));
    }

    public function testMoveToLeavesUploadActiveWhenTargetPathIsInvalid(): void
    {
        $stream = \GuzzleHttp\Psr7\Utils::streamFor('Foo bar!');
        $uploadedFile = new UploadedFile($stream, $stream->getSize(), UPLOAD_ERR_OK, 'filename.txt', 'text/plain');

        try {
            $uploadedFile->moveTo('');
            self::fail('Expected invalid target path exception');
        } catch (\InvalidArgumentException $e) {
            self::assertFalse($uploadedFile->isMoved());
            self::assertSame($stream, $uploadedFile->getStream());
        }
    }

    public function testMoveToLeavesUploadActiveWhenTargetCannotBeOpened(): void
    {
        $stream = \GuzzleHttp\Psr7\Utils::streamFor('Foo bar!');
        $uploadedFile = new UploadedFile($stream, $stream->getSize(), UPLOAD_ERR_OK, 'filename.txt', 'text/plain');
        $target = sys_get_temp_dir().'/missing-upload-dir-'.bin2hex(random_bytes(8)).'/target.txt';

        try {
            $uploadedFile->moveTo($target);
            self::fail('Expected target open exception');
        } catch (\RuntimeException $e) {
            self::assertFalse($uploadedFile->isMoved());
            self::assertSame($stream, $uploadedFile->getStream());
            self::assertFileDoesNotExist($target);
        }
    }

    public function testMoveToRedactsUserInfoInException(): void
    {
        $wrapper = new class {
            /** @var resource|null */
            public $context;

            public function rename(): bool
            {
                return false;
            }
        };
        stream_wrapper_register('psr7-upload', get_class($wrapper));
        $uploadedFile = new UploadedFile('psr7-upload://host/from', 0, UPLOAD_ERR_OK);

        $this->expectException(\RuntimeException::class);
        $this->expectExceptionMessage('Uploaded file could not be moved to psr7-upload://***@host/to?versionId=1');

        try {
            $uploadedFile->moveTo('psr7-upload://user:pass@host/to?versionId=1');
        } finally {
            stream_wrapper_unregister('psr7-upload');
        }
    }

    public function testMoveToCopiesNonSeekableStreamBackedUploadFromCurrentPosition(): void
    {
        $stream = new NoSeekStream(\GuzzleHttp\Psr7\Utils::streamFor('Foo bar!'));
        $uploadedFile = new UploadedFile($stream, null, UPLOAD_ERR_OK, 'filename.txt', 'text/plain');

        self::assertSame('Foo ', $uploadedFile->getStream()->read(4));

        $this->cleanup[] = $to = tempnam(sys_get_temp_dir(), 'non_seekable_upload');
        $uploadedFile->moveTo($to);

        self::assertSame('bar!', file_get_contents($to));
    }

    public function testMoveToCopiesCompleteSeekableStreamBackedUploadAfterPartialRead(): void
    {
        $stream = \GuzzleHttp\Psr7\Utils::streamFor('Foo bar!');
        $uploadedFile = new UploadedFile($stream, $stream->getSize(), UPLOAD_ERR_OK, 'filename.txt', 'text/plain');

        self::assertSame('Foo ', $uploadedFile->getStream()->read(4));

        $this->cleanup[] = $to = tempnam(sys_get_temp_dir(), 'seekable_upload');
        $uploadedFile->moveTo($to);

        self::assertSame('Foo bar!', file_get_contents($to));
    }

    public function testMoveToCopiesCompleteSeekableStreamBackedUploadFromEnd(): void
    {
        $stream = \GuzzleHttp\Psr7\Utils::streamFor('Foo bar!');
        $uploadedFile = new UploadedFile($stream, $stream->getSize(), UPLOAD_ERR_OK, 'filename.txt', 'text/plain');

        self::assertSame('Foo bar!', $uploadedFile->getStream()->getContents());

        $this->cleanup[] = $to = tempnam(sys_get_temp_dir(), 'seekable_upload');
        $uploadedFile->moveTo($to);

        self::assertSame('Foo bar!', file_get_contents($to));
    }

    public function testMoveToLeavesUploadActiveWhenSeekableStreamCannotRewind(): void
    {
        $stream = FnStream::decorate(\GuzzleHttp\Psr7\Utils::streamFor('Foo bar!'), [
            'isSeekable' => function (): bool {
                return true;
            },
            'rewind' => function (): void {
                throw new \RuntimeException('Unable to rewind stream');
            },
        ]);
        $uploadedFile = new UploadedFile($stream, 8, UPLOAD_ERR_OK, 'filename.txt', 'text/plain');
        $this->cleanup[] = $to = tempnam(sys_get_temp_dir(), 'seekable_upload');

        $this->expectException(\RuntimeException::class);
        $this->expectExceptionMessage('Unable to rewind stream');

        try {
            $uploadedFile->moveTo($to);
        } catch (\RuntimeException $e) {
            self::assertFalse($uploadedFile->isMoved());

            throw $e;
        }
    }
}
