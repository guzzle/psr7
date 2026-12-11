<?php

declare(strict_types=1);

namespace GuzzleHttp\Tests\Psr7;

use GuzzleHttp\Psr7\BufferStream;
use GuzzleHttp\Psr7\DroppingStream;
use GuzzleHttp\Psr7\FnStream;
use PHPUnit\Framework\TestCase;

class DroppingStreamTest extends TestCase
{
    public function testRejectsNegativeMaximumLength(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('Maximum length must be a non-negative integer');

        new DroppingStream(new BufferStream(), -1);
    }

    public function testBeginsDroppingWhenSizeExceeded(): void
    {
        $stream = new BufferStream();
        $drop = new DroppingStream($stream, 5);
        self::assertSame(3, $drop->write('hel'));
        self::assertSame(2, $drop->write('lo'));
        self::assertSame(5, $drop->getSize());
        self::assertSame('hello', $drop->read(5));
        self::assertSame(0, $drop->getSize());
        $drop->write('12345678910');
        self::assertSame(5, $stream->getSize());
        self::assertSame(5, $drop->getSize());
        self::assertSame('12345', (string) $drop);
        self::assertSame(0, $drop->getSize());
        $drop->write('hello');
        self::assertSame(0, $drop->write('test'));
    }

    public function testWriteThrowsWhenSizeIsUnknown(): void
    {
        $stream = new BufferStream();
        $drop = new DroppingStream(FnStream::decorate($stream, [
            'getSize' => static fn (): ?int => null,
        ]), 5);

        try {
            $drop->write('hello');
            self::fail('Expected write to fail');
        } catch (\RuntimeException $e) {
            self::assertSame('Cannot write to a DroppingStream over a stream of unknown size', $e->getMessage());
        }

        self::assertSame('', (string) $stream);
    }

    public function testReadRejectsNegativeLength(): void
    {
        $drop = new DroppingStream(new BufferStream(), 5);

        $this->expectException(\RuntimeException::class);
        $this->expectExceptionMessage('Length parameter cannot be negative');

        $drop->read(-1);
    }
}
