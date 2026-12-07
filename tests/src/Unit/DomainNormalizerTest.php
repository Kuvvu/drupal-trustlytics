<?php

declare(strict_types=1);

namespace Drupal\Tests\trustlytics\Unit;

use Drupal\Tests\UnitTestCase;
use Drupal\trustlytics\Service\DomainNormalizer;

/**
 * Tests the DomainNormalizer service.
 *
 * @coversDefaultClass \Drupal\trustlytics\Service\DomainNormalizer
 * @group trustlytics
 */
final class DomainNormalizerTest extends UnitTestCase {

  /**
   * The service under test.
   */
  private DomainNormalizer $normalizer;

  /**
   * {@inheritdoc}
   */
  protected function setUp(): void {
    parent::setUp();
    $this->normalizer = new DomainNormalizer();
  }

  /**
   * Tests extracting and normalizing domains from snippets and bare inputs.
   *
   * @covers ::extractDomain
   * @covers ::normalizeDomain
   * @dataProvider providerExtractDomain
   */
  public function testExtractDomain(string $input, string $expected): void {
    $this->assertSame($expected, $this->normalizer->extractDomain($input));
  }

  /**
   * Data provider for ::testExtractDomain().
   *
   * @return array<string, array{0: string, 1: string}>
   *   Test cases keyed by description.
   */
  public static function providerExtractDomain(): array {
    return [
      'full official snippet with comments' => [
        "<!-- Trustlytics -->\n<script defer data-domain=\"EXAMPLE.CH\" src=\"https://app.trustlytics.ch/tl.js\"></script>\n<!-- End Trustlytics Code -->",
        'example.ch',
      ],
      'single quoted data-domain with spaces' => [
        "<script defer data-domain = 'www.sub.example.com' src='https://app.trustlytics.ch/tl.js'></script>",
        'sub.example.com',
      ],
      'bare domain' => [
        'trustlytics.ch',
        'trustlytics.ch',
      ],
      'full URL with path and query' => [
        'https://www.My-Company.ch/de/contact?ref=1#top',
        'my-company.ch',
      ],
      'domain with port and trailing dot' => [
        'example.org:8443.',
        'example.org',
      ],
      'empty string' => [
        '   ',
        '',
      ],
      'incomplete script tag without data-domain' => [
        '<script defer src="https://app.trustlytics.ch/tl.js"></script>',
        '',
      ],
      'xss attempt in data-domain' => [
        '<script data-domain="example.ch&quot; onload=&quot;alert(1)" src="https://app.trustlytics.ch/tl.js"></script>',
        '',
      ],
      'localhost without TLD is rejected' => [
        'localhost',
        '',
      ],
      'plain sentence is rejected' => [
        'some random text with spaces',
        '',
      ],
    ];
  }

  /**
   * Tests IDN / Umlaut domain normalization when ext-intl is available.
   *
   * @covers ::extractDomain
   * @covers ::normalizeDomain
   */
  public function testIdnDomainNormalization(): void {
    if (!function_exists('idn_to_ascii') || !defined('INTL_IDNA_VARIANT_UTS46')) {
      $this->markTestSkipped('The PHP intl extension is required for IDN tests.');
    }

    $snippet = '<script defer data-domain="www.müller.ch" src="https://app.trustlytics.ch/tl.js"></script>';
    $this->assertSame('xn--mller-kva.ch', $this->normalizer->extractDomain($snippet));
  }

  /**
   * Tests script URL sanitization and origin extraction.
   *
   * @covers ::sanitizeScriptUrl
   * @covers ::extractOrigin
   */
  public function testScriptUrlAndOrigin(): void {
    $this->assertSame(
      'https://app.trustlytics.ch/tl.js',
      $this->normalizer->sanitizeScriptUrl('')
    );
    $this->assertSame(
      'https://app.trustlytics.ch',
      $this->normalizer->extractOrigin('')
    );
    $this->assertSame(
      '',
      $this->normalizer->sanitizeScriptUrl('http://insecure.example.com/tl.js')
    );
    $this->assertSame(
      '',
      $this->normalizer->sanitizeScriptUrl('javascript:alert(1)')
    );
    $this->assertSame(
      '',
      $this->normalizer->sanitizeScriptUrl('https://app.trustlytics.ch/tl.js" onclick="alert(1)')
    );
    $this->assertSame(
      '',
      $this->normalizer->sanitizeScriptUrl('https://app.trustlytics.ch/<script>')
    );
  }

}
