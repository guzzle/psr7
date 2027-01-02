<?php

declare(strict_types=1);

namespace GuzzleHttp\Tests\Psr7;

use GuzzleHttp\Psr7;
use PHPUnit\Framework\TestCase;

class QueryTest extends TestCase
{
    public static function parseQueryProvider(): array
    {
        return [
            // Does not need to parse when the string is empty
            ['', []],
            // Can parse mult-values items
            ['q=a&q=b', ['q' => ['a', 'b']]],
            // Can parse multi-valued items that use numeric indices
            ['q[0]=a&q[1]=b', ['q[0]' => 'a', 'q[1]' => 'b']],
            // Can parse duplicates and does not include numeric indices
            ['q[]=a&q[]=b', ['q[]' => ['a', 'b']]],
            // Ensures that the value of "q" is an array even though one value
            ['q[]=a', ['q[]' => 'a']],
            // Does not modify "." to "_" like PHP's parse_str()
            ['q.a=a&q.b=b', ['q.a' => 'a', 'q.b' => 'b']],
            // Can decode %20 to " "
            ['q%20a=a%20b', ['q a' => 'a b']],
            // Can parse funky strings with no values by assigning each to null
            ['q&a', ['q' => null, 'a' => null]],
            // Does not strip trailing equal signs
            ['data=abc=', ['data' => 'abc=']],
            // Can store duplicates without affecting other values
            ['foo=a&foo=b&?µ=c', ['foo' => ['a', 'b'], '?µ' => 'c']],
            // Sets value to null when no "=" is present
            ['foo', ['foo' => null]],
            // Preserves "0" keys.
            ['0', ['0' => null]],
            // Sets the value to an empty string when "=" is present
            ['0=', ['0' => '']],
            // Preserves empty keys
            ['=', ['' => '']],
            ['=v&a=1', ['' => 'v', 'a' => '1']],
            // Preserves falsey keys
            ['var=0', ['var' => '0']],
            ['a[b][c]=1&a[b][c]=2', ['a[b][c]' => ['1', '2']]],
            ['a[b]=c&a[d]=e', ['a[b]' => 'c', 'a[d]' => 'e']],
            // Ensure it doesn't leave things behind with repeated values
            // Can parse mult-values items
            ['q=a&q=b&q=c', ['q' => ['a', 'b', 'c']]],
            // Keeps first null when parsing mult-values
            ['q&q=&q=a', ['q' => [null, '', 'a']]],
        ];
    }

    /**
     * @dataProvider parseQueryProvider
     */
    public function testParsesQueries(string $input, array $output): void
    {
        $result = Psr7\Query::parse($input);
        self::assertSame($output, $result);
    }

    public static function emptySegmentProvider(): array
    {
        return [
            ['&', []],
            ['&&', []],
            ['a=1&&b=2', ['a' => '1', 'b' => '2']],
            ['&a=1&b=2', ['a' => '1', 'b' => '2']],
            ['a=1&b=2&', ['a' => '1', 'b' => '2']],
        ];
    }

    /**
     * @dataProvider emptySegmentProvider
     */
    public function testIgnoresEmptySegments(string $input, array $output): void
    {
        $result = Psr7\Query::parse($input);
        self::assertSame($output, $result);
    }

    public function testDoesNotDecode(): void
    {
        $str = 'foo%20=bar';
        $data = Psr7\Query::parse($str, false);
        self::assertSame(['foo%20' => 'bar'], $data);
    }

    /**
     * @dataProvider parseQueryProvider
     */
    public function testParsesAndBuildsQueries(string $input): void
    {
        $result = Psr7\Query::parse($input, false);
        self::assertSame($input, Psr7\Query::build($result, false));
    }

    public function testEncodesWithRfc1738(): void
    {
        $str = Psr7\Query::build(['foo bar' => 'baz+'], PHP_QUERY_RFC1738);
        self::assertSame('foo+bar=baz%2B', $str);
    }

    public function testEncodesWithRfc3986(): void
    {
        $str = Psr7\Query::build(['foo bar' => 'baz+'], PHP_QUERY_RFC3986);
        self::assertSame('foo%20bar=baz%2B', $str);
    }

    public function testDoesNotEncode(): void
    {
        $str = Psr7\Query::build(['foo bar' => 'baz+'], false);
        self::assertSame('foo bar=baz+', $str);
    }

    public function testCanControlDecodingType(): void
    {
        $result = Psr7\Query::parse('var=foo+bar', PHP_QUERY_RFC3986);
        self::assertSame('foo+bar', $result['var']);
        $result = Psr7\Query::parse('var=foo+bar', PHP_QUERY_RFC1738);
        self::assertSame('foo bar', $result['var']);
    }

    public function testBuildBooleans(): void
    {
        $data = [
            'true' => true,
            'false' => false,
        ];
        self::assertEquals(http_build_query($data), Psr7\Query::build($data));

        $data = [
            'foo' => [true, 'true'],
            'bar' => [false, 'false'],
        ];
        self::assertEquals('foo=1&foo=true&bar=0&bar=false', Psr7\Query::build($data, PHP_QUERY_RFC1738));

        $data = [
            'foo' => true,
            'bar' => false,
        ];
        self::assertEquals('foo=true&bar=false', Psr7\Query::build($data, PHP_QUERY_RFC3986, false));
    }

    public function testBuildAcceptsStringableObjectValue(): void
    {
        $value = new class {
            public function __toString(): string
            {
                return 'bar baz';
            }
        };

        self::assertSame('foo=bar%20baz', Psr7\Query::build(['foo' => $value]));
    }

    public function testBuildAcceptsStringableObjectArrayValue(): void
    {
        $value = new class {
            public function __toString(): string
            {
                return 'bar';
            }
        };

        self::assertSame('foo=bar&foo=baz', Psr7\Query::build(['foo' => [$value, 'baz']]));
    }

    public function testBuildRejectsNestedArrayValue(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('Query string values must be scalar, null, or stringable objects');

        Psr7\Query::build(['foo' => ['bar' => ['baz']]]);
    }

    public function testBuildRejectsNestedListValue(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('Query string values must be scalar, null, or stringable objects');

        Psr7\Query::build(['foo' => [['bar']]]);
    }

    public function testBuildRejectsUnsupportedObjectValue(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('Query string values must be scalar, null, or stringable objects');

        Psr7\Query::build(['foo' => new \stdClass()]);
    }

    public function testBuildRejectsUnsupportedObjectArrayValue(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('Query string values must be scalar, null, or stringable objects');

        Psr7\Query::build(['foo' => ['bar', new \stdClass()]]);
    }

    /**
     * @dataProvider nonFiniteFloatProvider
     */
    public function testBuildRejectsNonFiniteFloatValue(float $value): void
    {
        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('Query string values must be finite; non-finite floats are not supported.');

        Psr7\Query::build(['foo' => $value]);
    }

    /**
     * @dataProvider nonFiniteFloatProvider
     */
    public function testBuildRejectsNonFiniteFloatValueInArray(float $value): void
    {
        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('Query string values must be finite; non-finite floats are not supported.');

        Psr7\Query::build(['foo' => [$value]]);
    }

    public static function nonFiniteFloatProvider(): array
    {
        return [
            'NAN' => [\NAN],
            'INF' => [\INF],
            '-INF' => [-\INF],
        ];
    }
}
