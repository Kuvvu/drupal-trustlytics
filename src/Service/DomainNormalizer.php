<?php

declare(strict_types=1);

namespace Drupal\trustlytics\Service;

use Drupal\Component\Utility\UrlHelper;

/**
 * Extracts, normalizes and validates Trustlytics tracking domains and URLs.
 */
final class DomainNormalizer {

  /**
   * Default Trustlytics tracking script URL.
   */
  public const DEFAULT_SCRIPT_URL = 'https://app.trustlytics.ch/tl.js';

  /**
   * Extracts and normalizes a domain from a pasted snippet or bare hostname.
   *
   * @param string $input
   *   The raw user input (either full <script> snippet, URL, or bare domain).
   *
   * @return string
   *   The normalized ASCII/Punycode domain, or an empty string if invalid.
   */
  public function extractDomain(string $input): string {
    $candidate = $this->extractCandidate($input);
    if ($candidate === '') {
      return '';
    }

    return $this->normalizeDomain($candidate);
  }

  /**
   * Checks whether the input contains an IDN domain that requires ext-intl.
   *
   * @param string $input
   *   The raw user input (snippet, URL, or bare domain).
   *
   * @return bool
   *   TRUE if the input has non-ASCII hostname characters and ext-intl is
   *   unavailable, FALSE otherwise.
   */
  public function requiresIntlExtension(string $input): bool {
    if (function_exists('idn_to_ascii') && defined('INTL_IDNA_VARIANT_UTS46')) {
      return FALSE;
    }

    $candidate = $this->extractCandidate($input);
    if ($candidate === '') {
      return FALSE;
    }

    $host = $this->stripHostDecorations($candidate);
    return $host !== '' && preg_match('/[^\x20-\x7e]/', $host) === 1;
  }

  /**
   * Normalizes a domain candidate into a valid lowercase ASCII hostname.
   *
   * Strips protocol schemes, paths, ports, and a leading "www.", and converts
   * internationalized domain names (IDN/Umlaut) to Punycode when ext-intl is
   * available.
   *
   * @param string $domain
   *   The raw domain or URL string.
   *
   * @return string
   *   The normalized hostname, or an empty string if invalid.
   */
  public function normalizeDomain(string $domain): string {
    $value = $this->stripHostDecorations($domain);
    if ($value === '') {
      return '';
    }

    // Convert IDN / Umlaut domains (e.g. müller.ch -> xn--mller-kva.ch).
    if (preg_match('/[^\x20-\x7e]/', $value) === 1) {
      if (!function_exists('idn_to_ascii') || !defined('INTL_IDNA_VARIANT_UTS46')) {
        return '';
      }
      $ascii = idn_to_ascii($value, IDNA_DEFAULT, INTL_IDNA_VARIANT_UTS46);
      if (!is_string($ascii) || $ascii === '') {
        return '';
      }
      $value = strtolower($ascii);
    }

    // Validate RFC 1123 / DNS hostname limits and TLD format.
    if (strlen($value) > 253) {
      return '';
    }

    $pattern = '/^(?:[a-z0-9](?:[a-z0-9-]{0,61}[a-z0-9])?\.)+(?:[a-z]{2,63}|xn--[a-z0-9-]{2,59})$/';
    if (preg_match($pattern, $value) !== 1) {
      return '';
    }

    return $value;
  }

  /**
   * Validates and normalizes the tracking script URL.
   *
   * @param string $url
   *   Configured script URL, or empty to fall back to the default URL.
   *
   * @return string
   *   A valid HTTPS URL, or an empty string if invalid.
   */
  public function sanitizeScriptUrl(string $url): string {
    $trimmed = trim($url);
    if ($trimmed === '') {
      $trimmed = self::DEFAULT_SCRIPT_URL;
    }

    if (!str_starts_with(strtolower($trimmed), 'https://')) {
      return '';
    }

    if (!UrlHelper::isValid($trimmed, TRUE)) {
      return '';
    }

    if (preg_match('/["\'<>]/', $trimmed) === 1) {
      return '';
    }

    return $trimmed;
  }

  /**
   * Extracts the HTTPS origin (scheme, host, optional port) from a script URL.
   *
   * @param string $url
   *   The tracking script URL.
   *
   * @return string
   *   The origin (for example "https://app.trustlytics.ch"), or empty string.
   */
  public function extractOrigin(string $url): string {
    $sanitized = $this->sanitizeScriptUrl($url);
    if ($sanitized === '') {
      return '';
    }

    $parts = parse_url($sanitized);
    if (!is_array($parts) || empty($parts['scheme']) || empty($parts['host'])) {
      return '';
    }

    $origin = strtolower($parts['scheme']) . '://' . strtolower($parts['host']);
    if (!empty($parts['port'])) {
      $origin .= ':' . (int) $parts['port'];
    }

    return $origin;
  }

  /**
   * Extracts a raw domain candidate from a pasted snippet or single token.
   */
  private function extractCandidate(string $input): string {
    $trimmed = trim($input);
    if ($trimmed === '') {
      return '';
    }

    // Extract data-domain="..." or data-domain='...' from a pasted snippet.
    if (preg_match('/data-domain\s*=\s*["\']([^"\']+)["\']/i', $trimmed, $matches) === 1) {
      return trim($matches[1]);
    }

    // Reject HTML markup or multi-token text without a data-domain attribute.
    if (preg_match('/[\s<>]/', $trimmed) === 1) {
      return '';
    }

    return $trimmed;
  }

  /**
   * Lowercases and strips scheme, path, query, port, dots, and leading www.
   */
  private function stripHostDecorations(string $domain): string {
    $value = trim($domain);
    if ($value === '') {
      return '';
    }

    $value = function_exists('mb_strtolower')
      ? mb_strtolower($value, 'UTF-8')
      : strtolower($value);

    // Strip URL scheme (e.g. https://example.ch/path) or protocol-relative //.
    if (str_contains($value, '://')) {
      $host = parse_url($value, PHP_URL_HOST);
      $value = is_string($host) ? $host : '';
    }
    elseif (str_starts_with($value, '//')) {
      $host = parse_url('https:' . $value, PHP_URL_HOST);
      $value = is_string($host) ? $host : '';
    }
    else {
      // Strip path, query string, or fragment.
      $value = (string) preg_replace('~[/?#].*$~', '', $value);
      // Strip port suffix if present.
      $colon_pos = strpos($value, ':');
      if ($colon_pos !== FALSE) {
        $value = substr($value, 0, $colon_pos);
      }
    }

    $value = trim($value, '.');
    if (str_starts_with($value, 'www.') && strlen($value) > 4) {
      $value = substr($value, 4);
    }

    return $value;
  }

}
