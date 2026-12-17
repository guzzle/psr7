<?php

declare(strict_types=1);

namespace GuzzleHttp\Psr7;

use Psr\Http\Message\UriInterface;

final class UriRedactor
{
    private function __construct()
    {
    }

    /**
     * Redact the user info part of a URI.
     *
     * Returns the URI with the whole userinfo component replaced by "***"
     * when one is present, so neither the username nor the password survives
     * into logs and diagnostics. A URI without userinfo is returned
     * unchanged.
     */
    public static function redactUserInfo(
        #[\SensitiveParameter]
        UriInterface $uri
    ): UriInterface {
        return $uri->getUserInfo() === '' ? $uri : $uri->withUserInfo('***');
    }

    /**
     * Redacts the userinfo of a raw URI string wherever it appears in a
     * subject string.
     *
     * The needle is taken verbatim from the raw URI rather than from parsed
     * components, so credentials that URI normalization would rewrite, such
     * as raw control bytes or unencoded reserved characters, are still found
     * in text that embeds the URI exactly as given, for example transport
     * error messages. A URI that does not start with a scheme and "://" is
     * treated as authority-form, a host and port with optional userinfo, after
     * any leading "//". One that starts with "?", "#", or a single "/" has no
     * userinfo.
     *
     * A URI that does not parse has no trustworthy authority boundary, so
     * everything between any scheme and its last "@" is redacted as a safe-side
     * fallback.
     *
     * @param string $subject Text that may embed the URI
     * @param string $uri     Raw URI whose userinfo is redacted in the text
     */
    public static function redactUserInfoInString(string $subject, string $uri): string
    {
        $needle = self::needle($uri);

        return $needle === null ? $subject : \str_replace($needle, '***@', $subject);
    }

    /**
     * Redacts the userinfo of a stream filename wherever it appears in a
     * subject string, including as PHP prints the filename in its own messages,
     * where it is masked only up to the first "@".
     *
     * A filename carries userinfo when it starts with a scheme of two or more
     * characters, "://", and a non-empty authority. Any other filename leaves
     * the subject unchanged. This errs on the side of masking: a relative path
     * that follows a scheme and "://" is read as an authority, a filename that
     * does not parse is redacted from its scheme to its last "@", and the
     * userinfo is replaced everywhere in the subject, not only in the authority.
     * A URL nested in the filename of another wrapper, such as a "php://filter"
     * resource, is not redacted.
     *
     * @param string $subject  Text that may embed the filename
     * @param string $filename Filename whose userinfo is redacted in the text
     */
    public static function redactUserInfoInFilename(string $subject, string $filename): string
    {
        // PHP reads a one-letter scheme as a Windows drive letter.
        if (\preg_match('%\A[A-Za-z0-9+.-]{2,}://[^/?#]%', $filename) === 0) {
            return $subject;
        }

        $needle = self::needle($filename);

        if ($needle === null) {
            return $subject;
        }

        $at = (int) \strpos($needle, '@');

        // PHP writes up to three dots over the userinfo before its first "@".
        return \str_replace([$needle, \str_repeat('.', \min(3, $at)).\substr($needle, $at)], '***@', $subject);
    }

    /**
     * Returns the userinfo of a raw URI string with its "@", or null.
     */
    private static function needle(string $uri): ?string
    {
        if (\strpos($uri, '@') === false) {
            return null;
        }

        $schemePosition = \strpos($uri, '://');

        // A scheme cannot contain '/', '?', or '#'.
        if ($schemePosition !== false && \strcspn($uri, '/?#') < $schemePosition) {
            $schemePosition = false;
        }

        if ($schemePosition !== false) {
            $remainder = \substr($uri, $schemePosition + 3);
        } elseif (\str_starts_with($uri, '//')) {
            $remainder = \substr($uri, 2);
        } elseif (\strcspn($uri, '/?#') === 0) {
            return null;
        } else {
            $remainder = $uri;
        }

        if (\parse_url($schemePosition === false ? 'http://'.$remainder : $uri) === false) {
            // Raw '/', '?', or '#' separators may sit inside the credentials
            // of a URI that defeats parse_url(), so the redaction cannot stop
            // at the apparent authority.
            $atPosition = \strrpos($remainder, '@');
        } else {
            $atPosition = \strrpos(\substr($remainder, 0, \strcspn($remainder, '/?#')), '@');
        }

        // An '@' only past the authority, or an empty userinfo, carries no
        // credentials to redact.
        return $atPosition === false || $atPosition === 0 ? null : \substr($remainder, 0, $atPosition).'@';
    }

    /**
     * Formats a URI for automatic diagnostics.
     *
     * The whole userinfo component is replaced by "***", and the query and
     * fragment are removed. The scheme, host, port, and path are preserved.
     * The returned string is diagnostic-escaped and the formatter never
     * throws.
     */
    public static function redactUriForMessage(
        #[\SensitiveParameter]
        UriInterface $uri
    ): string {
        try {
            $raw = (string) $uri;
        } catch (\Throwable $e) {
            return '[unavailable URI]';
        }

        try {
            if ($uri->getUserInfo() !== '') {
                $uri = $uri->withUserInfo('***');
            }

            return DiagnosticValue::escape((string) $uri->withQuery('')->withFragment(''));
        } catch (\Throwable $e) {
            return self::redactUriStringForMessage($raw);
        }
    }

    /**
     * Formats a raw URI for automatic diagnostics, including malformed input.
     *
     * The whole userinfo component is replaced by "***", and the query and
     * fragment are removed. The scheme, host, port, and path are preserved
     * where their boundaries can be determined safely. The returned string is
     * diagnostic-escaped and the formatter never throws.
     */
    public static function redactUriStringForMessage(
        #[\SensitiveParameter]
        string $uri
    ): string {
        try {
            $needle = self::needle($uri);

            if ($needle !== null && \strpbrk($needle, '?#') !== false) {
                // The last '@' may sit in the query or fragment.
                $uri = \substr($uri, 0, (int) \strpos($uri, $needle)).'***@';
            } else {
                $uri = self::redactUserInfoInString($uri, $uri);
            }

            return DiagnosticValue::escape(\substr($uri, 0, \strcspn($uri, '?#')));
        } catch (\Throwable $e) {
            return '[unavailable URI]';
        }
    }
}
