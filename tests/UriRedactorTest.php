<?php

declare(strict_types=1);

namespace GuzzleHttp\Tests\Psr7;

use GuzzleHttp\Psr7;
use PHPUnit\Framework\TestCase;
use Psr\Http\Message\UriInterface;

/**
 * @covers \GuzzleHttp\Psr7\UriRedactor
 */
class UriRedactorTest extends TestCase
{
    /**
     * @dataProvider redactUserInfoProvider
     */
    public function testRedactUserInfo(string $expected, string $uri): void
    {
        self::assertSame($expected, (string) Psr7\UriRedactor::redactUserInfo(new Psr7\Uri($uri)));
    }

    public static function redactUserInfoProvider(): iterable
    {
        yield 'username and password' => ['http://***@localhost/', 'http://my_user:secretPass@localhost/'];
        yield 'username only' => ['http://***@localhost/', 'http://ghp_TOKEN@localhost/'];
        yield 'empty password' => ['http://***@localhost/', 'http://user:@localhost/'];
        yield 'percent-encoded userinfo' => ['http://***@localhost/', 'http://us%40er:p%23ss@localhost/'];
        yield 'rest of the uri preserved' => ['https://***@example.com:8443/path?q=1#frag', 'https://user:pass@example.com:8443/path?q=1#frag'];
        yield 'plus sign in scheme' => ['svn+ssh://***@example.com/path', 'svn+ssh://user:secret@example.com/path'];
        yield 'ipv6 host' => ['http://***@[::1]:8080/', 'http://user:pass@[::1]:8080/'];
        yield 'already redacted' => ['http://***@localhost/', 'http://***@localhost/'];
        yield 'no userinfo' => ['http://localhost/', 'http://localhost/'];
    }

    public function testRedactUserInfoReturnsSameInstanceWithoutUserInfo(): void
    {
        $uri = new Psr7\Uri('http://localhost/');

        self::assertSame($uri, Psr7\UriRedactor::redactUserInfo($uri));
    }

    /**
     * @dataProvider redactQueryValuesProvider
     */
    public function testRedactQueryValues(string $expected, string $uri, array $keys): void
    {
        self::assertSame($expected, (string) Psr7\UriRedactor::redactQueryValues(new Psr7\Uri($uri), $keys));
    }

    public static function redactQueryValuesProvider(): iterable
    {
        yield 'one key' => [
            'http://localhost/?api_token=***&page=2',
            'http://localhost/?api_token=secret&page=2',
            ['api_token'],
        ];
        yield 'several keys in order' => [
            'https://example.com/callback?code=***&state=abc&signature=***',
            'https://example.com/callback?code=secret&state=abc&signature=secret',
            ['signature', 'code'],
        ];
        yield 'repeated key' => [
            'http://localhost/?token=***&next=%2f&token=***',
            'http://localhost/?token=one&next=%2f&token=two',
            ['token'],
        ];
        yield 'percent-encoded key' => [
            'http://localhost/?api%5Ftoken=***',
            'http://localhost/?api%5Ftoken=secret',
            ['api_token'],
        ];
        yield 'percent-encoded given key' => [
            'http://localhost/?api_token=***',
            'http://localhost/?api_token=secret',
            ['api%5Ftoken'],
        ];
        yield 'literal plus is distinct from space' => [
            'http://localhost/?a+b=***&a%20b=keep&a%2Bb=***',
            'http://localhost/?a+b=one&a%20b=keep&a%2Bb=two',
            ['a+b'],
        ];
        yield 'empty value' => [
            'http://localhost/?api_token=***',
            'http://localhost/?api_token=',
            ['api_token'],
        ];
        yield 'key without value' => [
            'http://localhost/?api_token',
            'http://localhost/?api_token',
            ['api_token'],
        ];
        yield 'exact match only' => [
            'http://localhost/?api_token_id=5&Api_Token=x',
            'http://localhost/?api_token_id=5&Api_Token=x',
            ['api_token'],
        ];
        yield 'rest of the uri preserved' => [
            'https://user:pass@example.com:8443/path?api_token=***#frag',
            'https://user:pass@example.com:8443/path?api_token=secret#frag',
            ['api_token'],
        ];
        yield 'already redacted' => [
            'http://localhost/?api_token=***',
            'http://localhost/?api_token=***',
            ['api_token'],
        ];
        yield 'no query' => [
            'http://localhost/',
            'http://localhost/',
            ['api_token'],
        ];
    }

    public function testRedactQueryValuesReturnsSameInstanceWithoutMatchingKey(): void
    {
        $uri = new Psr7\Uri('http://localhost/?page=2');

        self::assertSame($uri, Psr7\UriRedactor::redactQueryValues($uri, ['api_token']));
    }

    /**
     * @dataProvider redactFragmentProvider
     */
    public function testRedactFragment(string $expected, string $uri): void
    {
        self::assertSame($expected, (string) Psr7\UriRedactor::redactFragment(new Psr7\Uri($uri)));
    }

    public static function redactFragmentProvider(): iterable
    {
        yield 'fragment' => ['https://example.com/callback#***', 'https://example.com/callback#access_token=secret&token_type=bearer'];
        yield 'rest of the uri preserved' => ['https://user:pass@example.com:8443/path?q=1#***', 'https://user:pass@example.com:8443/path?q=1#frag'];
        yield 'already redacted' => ['http://localhost/#***', 'http://localhost/#***'];
        yield 'no fragment' => ['http://localhost/?q=1', 'http://localhost/?q=1'];
    }

    public function testRedactFragmentReturnsSameInstanceWithoutFragment(): void
    {
        $uri = new Psr7\Uri('http://localhost/');

        self::assertSame($uri, Psr7\UriRedactor::redactFragment($uri));
    }

    /**
     * @dataProvider redactUserInfoInStringProvider
     */
    public function testRedactUserInfoInString(string $expected, string $subject, string $uri): void
    {
        self::assertSame($expected, Psr7\UriRedactor::redactUserInfoInString($subject, $uri));
    }

    public static function redactUserInfoInStringProvider(): iterable
    {
        yield 'full uri embedded' => [
            "Failed to connect to 'http://***@localhost:8125'",
            "Failed to connect to 'http://my_user:secretPass@localhost:8125'",
            'http://my_user:secretPass@localhost:8125',
        ];
        yield 'embedded without scheme' => [
            'Could not resolve ***@localhost',
            'Could not resolve ghp_TOKEN@localhost',
            'http://ghp_TOKEN@localhost/',
        ];
        yield 'multiple occurrences' => [
            'via http://***@localhost and http://***@localhost',
            'via http://user:pass@localhost and http://user:pass@localhost',
            'http://user:pass@localhost',
        ];
        yield 'authority-form uri' => [
            "Unsupported proxy syntax in '***@localhost:8125'",
            "Unsupported proxy syntax in 'user:pass@localhost:8125'",
            'user:pass@localhost:8125',
        ];
        yield 'network-path reference' => [
            'via //***@localhost:8125/path',
            'via //user:pass@localhost:8125/path',
            '//user:pass@localhost:8125/path',
        ];
        yield 'query-only reference' => [
            'via ?mail=user@example.com',
            'via ?mail=user@example.com',
            '?mail=user@example.com',
        ];
        yield 'fragment-only reference' => [
            'via #user@example.com',
            'via #user@example.com',
            '#user@example.com',
        ];
        yield 'non-http scheme' => [
            'via socks5h://***@localhost:1080',
            'via socks5h://user:pass@localhost:1080',
            'socks5h://user:pass@localhost:1080',
        ];
        yield 'ipv6 host' => [
            'via http://***@[::1]:8080',
            'via http://user:pass@[::1]:8080',
            'http://user:pass@[::1]:8080',
        ];
        yield 'raw control bytes in credentials' => [
            'Failed to connect to http://***@localhost:8125',
            "Failed to connect to http://user:se\x01cr\x7Fet@localhost:8125",
            "http://user:se\x01cr\x7Fet@localhost:8125",
        ];
        yield 'raw at sign in credentials' => [
            'http://***@localhost',
            'http://user:p@ss@localhost',
            'http://user:p@ss@localhost',
        ];
        yield 'raw slash in credentials' => [
            "Unsupported proxy syntax in 'http://***@localhost:8125'",
            "Unsupported proxy syntax in 'http://user:se/cret@localhost:8125'",
            'http://user:se/cret@localhost:8125',
        ];
        yield 'raw question mark in credentials' => [
            "Unsupported proxy syntax in 'http://***@localhost:8125'",
            "Unsupported proxy syntax in 'http://user:se?cret@localhost:8125'",
            'http://user:se?cret@localhost:8125',
        ];
        yield 'raw hash in credentials' => [
            "Unsupported proxy syntax in 'http://***@localhost:8125'",
            "Unsupported proxy syntax in 'http://user:se#cret@localhost:8125'",
            'http://user:se#cret@localhost:8125',
        ];
        yield 'multiple raw at signs across a raw slash' => [
            "Unsupported proxy syntax in 'http://***@real.example'",
            "Unsupported proxy syntax in 'http://user:old@localhost:99999999/se:cret@real.example'",
            'http://user:old@localhost:99999999/se:cret@real.example',
        ];
        yield 'multiple raw at signs across a raw question mark' => [
            "Unsupported proxy syntax in 'http://***@real.example'",
            "Unsupported proxy syntax in 'http://user:old@localhost:99999999?se:cret@real.example'",
            'http://user:old@localhost:99999999?se:cret@real.example',
        ];
        yield 'multiple raw at signs across a raw hash' => [
            "Unsupported proxy syntax in 'http://***@real.example'",
            "Unsupported proxy syntax in 'http://user:old@localhost:99999999#se:cret@real.example'",
            'http://user:old@localhost:99999999#se:cret@real.example',
        ];
        yield 'multiple raw at signs in authority-form' => [
            "Unsupported proxy syntax in '***@real.example'",
            "Unsupported proxy syntax in 'user:old@localhost:99999999/se:cret@real.example'",
            'user:old@localhost:99999999/se:cret@real.example',
        ];
        yield 'at sign only in path' => [
            "Failed to connect to 'http://localhost:8125/health@check'",
            "Failed to connect to 'http://localhost:8125/health@check'",
            'http://localhost:8125/health@check',
        ];
        yield 'at sign only in query' => [
            'via http://localhost:8125?q=user@example.com',
            'via http://localhost:8125?q=user@example.com',
            'http://localhost:8125?q=user@example.com',
        ];
        yield 'at sign only in fragment' => [
            'via http://localhost:8125#frag@ment',
            'via http://localhost:8125#frag@ment',
            'http://localhost:8125#frag@ment',
        ];
        yield 'at sign only before the scheme' => [
            'via we@ird://host',
            'via we@ird://host',
            'we@ird://host',
        ];
        yield 'scheme separator only in path' => [
            "Unsupported proxy syntax in '***@localhost:8125/a://b'",
            "Unsupported proxy syntax in 'user:pass@localhost:8125/a://b'",
            'user:pass@localhost:8125/a://b',
        ];
        yield 'scheme separator only in query' => [
            "Unsupported proxy syntax in '***@localhost:8125?next=http://example.com'",
            "Unsupported proxy syntax in 'user:pass@localhost:8125?next=http://example.com'",
            'user:pass@localhost:8125?next=http://example.com',
        ];
        yield 'scheme separator only in fragment' => [
            "Unsupported proxy syntax in '***@localhost:8125#a://b'",
            "Unsupported proxy syntax in 'user:pass@localhost:8125#a://b'",
            'user:pass@localhost:8125#a://b',
        ];
        yield 'uri not embedded in subject' => [
            'Connection refused',
            'Connection refused',
            'http://user:pass@localhost',
        ];
        yield 'no userinfo' => ['error text', 'error text', 'http://localhost:8125'];
        yield 'empty uri' => ['error text', 'error text', ''];
        yield 'empty userinfo' => ['http://@localhost', 'http://@localhost', 'http://@localhost'];
    }

    /**
     * @dataProvider redactUserInfoInFilenameProvider
     */
    public function testRedactUserInfoInFilename(string $expected, string $subject, string $filename): void
    {
        self::assertSame($expected, Psr7\UriRedactor::redactUserInfoInFilename($subject, $filename));
    }

    public static function redactUserInfoInFilenameProvider(): iterable
    {
        yield 'url' => [
            'ftp://***@localhost/file',
            'ftp://user:pass@localhost/file',
            'ftp://user:pass@localhost/file',
        ];
        yield 'url embedded in an error' => [
            'Unable to copy /tmp/a@b to ftp://***@localhost/file',
            'Unable to copy /tmp/a@b to ftp://user:pass@localhost/file',
            'ftp://user:pass@localhost/file',
        ];
        yield 'username only' => [
            'ftp://***@localhost/file',
            'ftp://token@localhost/file',
            'ftp://token@localhost/file',
        ];
        yield 'raw at sign in credentials' => [
            'ftp://***@localhost/file',
            'ftp://user:p@ss@localhost/file',
            'ftp://user:p@ss@localhost/file',
        ];
        yield 'url as php masks it' => [
            'fopen(ftp://***@localhost/file)',
            'fopen(ftp://...@localhost/file)',
            'ftp://user:pass@localhost/file',
        ];
        yield 'short userinfo as php masks it' => [
            'fopen(ftp://***@localhost/file)',
            'fopen(ftp://..@localhost/file)',
            'ftp://ab@localhost/file',
        ];
        yield 'raw at sign in credentials as php masks it' => [
            'fopen(ftp://***@localhost/file)',
            'fopen(ftp://...@ss@localhost/file)',
            'ftp://user:p@ss@localhost/file',
        ];
        yield 'uppercase scheme' => [
            'FTP://***@localhost/file',
            'FTP://user:pass@localhost/file',
            'FTP://user:pass@localhost/file',
        ];
        yield 'scheme with punctuation' => [
            'ssh2.sftp://***@localhost/file',
            'ssh2.sftp://user:pass@localhost/file',
            'ssh2.sftp://user:pass@localhost/file',
        ];
        yield 'query and fragment' => [
            's3://***@bucket/key?versionId=1#entry',
            's3://key:secret@bucket/key?versionId=1#entry',
            's3://key:secret@bucket/key?versionId=1#entry',
        ];
        yield 'at sign only past the authority' => [
            'Unable to open s3://bucket/a@b?c=d@e#f@g',
            'Unable to open s3://bucket/a@b?c=d@e#f@g',
            's3://bucket/a@b?c=d@e#f@g',
        ];
        yield 'empty authority' => ['s3://?c=d@e', 's3://?c=d@e', 's3://?c=d@e'];
        yield 'authority that does not parse' => [
            'ftp://***@b',
            'ftp://localhost:99999999/a@b',
            'ftp://localhost:99999999/a@b',
        ];
        yield 'absolute path' => ['/tmp/a@b?c#d', '/tmp/a@b?c#d', '/tmp/a@b?c#d'];
        yield 'relative path' => ['Unable to open a@b.txt', 'Unable to open a@b.txt', 'a@b.txt'];
        yield 'relative path before a scheme' => ['a@b/cd://e', 'a@b/cd://e', 'a@b/cd://e'];
        yield 'windows path' => ['C:\\dir\\a@b.txt', 'C:\\dir\\a@b.txt', 'C:\\dir\\a@b.txt'];
        yield 'windows path with forward slashes' => ['C://a@b.txt', 'C://a@b.txt', 'C://a@b.txt'];
        yield 'file url' => ['file:///a@b?c#d', 'file:///a@b?c#d', 'file:///a@b?c#d'];
        yield 'local path after a scheme' => [
            'zip:///a@b.zip#entry',
            'zip:///a@b.zip#entry',
            'zip:///a@b.zip#entry',
        ];
        yield 'php filter' => [
            'php://filter/read=string.rot13/resource=a@b.txt',
            'php://filter/read=string.rot13/resource=a@b.txt',
            'php://filter/read=string.rot13/resource=a@b.txt',
        ];
        yield 'data uri' => ['data:text/plain,a@b', 'data:text/plain,a@b', 'data:text/plain,a@b'];
    }

    /**
     * @dataProvider redactUriForMessageProvider
     */
    public function testRedactUriForMessage(string $expected, string $uri): void
    {
        self::assertSame($expected, Psr7\UriRedactor::redactUriForMessage(new Psr7\Uri($uri)));
    }

    public static function redactUriForMessageProvider(): iterable
    {
        yield 'credentials and sensitive components' => [
            'https://***@example.com:8443/path',
            'https://user:pass@example.com:8443/path?token=secret#private',
        ];
        yield 'username only' => [
            'https://***@0x7f000001/path',
            'https://token@0x7f000001/path?secret',
        ];
        yield 'no credentials' => [
            'https://example.com/path',
            'https://example.com/path?token=secret#private',
        ];
    }

    public function testRedactUriForMessageFallsBackWhenComponentAccessThrows(): void
    {
        $uri = $this->createMock(UriInterface::class);
        $uri->method('__toString')->willReturn('https://user:pass@example.com/path?token=secret');
        $uri->method('getUserInfo')->willThrowException(new \RuntimeException('failed'));

        self::assertSame('https://***@example.com/path', Psr7\UriRedactor::redactUriForMessage($uri));
    }

    /**
     * @dataProvider redactUriStringForMessageProvider
     */
    public function testRedactUriStringForMessage(string $expected, string $uri): void
    {
        self::assertSame($expected, Psr7\UriRedactor::redactUriStringForMessage($uri));
    }

    public static function redactUriStringForMessageProvider(): iterable
    {
        yield 'malformed port and credentials' => [
            'https://***@example.com:bad/path',
            'https://user:pass@example.com:bad/path?token=secret#private',
        ];
        yield 'malformed port and an at sign in the path' => [
            'https://***@example.org/path',
            'https://example.com:bad/user@example.org/path?token=secret',
        ];
        yield 'malformed port and an at sign in the query' => [
            'https://***@',
            'https://example.com:bad/path?mail=user@example.org&token=secret',
        ];
        yield 'malformed port and an at sign in the fragment' => [
            'https://***@',
            'https://example.com:bad/path#token=secret&mail=user@example.org',
        ];
        yield 'network-path reference' => [
            '//***@localhost/path',
            '//user:pass@localhost/path?next=http://example.com/#private',
        ];
        yield 'relative reference' => ['/path', '/path?token=secret#private'];
        yield 'relative reference with an at sign in its path' => [
            '/user@example.com/profile',
            '/user@example.com/profile?token=secret',
        ];
        yield 'relative reference with an at sign in its query' => [
            '/path',
            '/path?mail=user@example.com&token=secret',
        ];
        yield 'diagnostic control escaping' => ['http://[::1]\\x0A', "http://[::1]\n"];
    }
}
