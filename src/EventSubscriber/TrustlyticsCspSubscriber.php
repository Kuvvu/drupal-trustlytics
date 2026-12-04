<?php

declare(strict_types=1);

namespace Drupal\trustlytics\EventSubscriber;

use Drupal\Core\Config\ConfigFactoryInterface;
use Drupal\Core\Render\AttachmentsInterface;
use Drupal\csp\CspEvents;
use Drupal\trustlytics\Service\DomainNormalizer;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;

/**
 * Adds the Trustlytics script and beacon origin to Content Security Policies.
 *
 * Only registered by TrustlyticsServiceProvider when the contributed `csp`
 * module is installed and enabled.
 */
final class TrustlyticsCspSubscriber implements EventSubscriberInterface {

  /**
   * Constructs a TrustlyticsCspSubscriber instance.
   *
   * @param \Drupal\Core\Config\ConfigFactoryInterface $configFactory
   *   The configuration factory.
   * @param \Drupal\trustlytics\Service\DomainNormalizer $domainNormalizer
   *   The domain normalizer service.
   */
  public function __construct(
    private readonly ConfigFactoryInterface $configFactory,
    private readonly DomainNormalizer $domainNormalizer,
  ) {}

  /**
   * {@inheritdoc}
   */
  public static function getSubscribedEvents(): array {
    if (!class_exists(CspEvents::class)) {
      return [];
    }

    return [
      CspEvents::POLICY_ALTER => ['onCspPolicyAlter'],
    ];
  }

  /**
   * Appends the Trustlytics origin to script-src and connect-src when active.
   *
   * Uses `object` instead of `PolicyAlterEvent` so static analysis succeeds
   * when the optional contributed `csp` module is not installed.
   *
   * @param object $alterEvent
   *   The CSP policy alter event instance.
   */
  public function onCspPolicyAlter(object $alterEvent): void {
    if (!method_exists($alterEvent, 'getResponse') || !method_exists($alterEvent, 'getPolicy')) {
      return;
    }

    $response = $alterEvent->getResponse();
    if (!$response instanceof AttachmentsInterface) {
      return;
    }

    $attachments = $response->getAttachments();
    if (!$this->hasTrustlyticsScript($attachments)) {
      return;
    }

    $config = $this->configFactory->get('trustlytics.settings');
    $origin = $this->domainNormalizer->extractOrigin((string) ($config->get('script_url') ?? ''));
    if ($origin === '') {
      return;
    }

    $policy = $alterEvent->getPolicy();
    if (!is_object($policy) || !method_exists($policy, 'fallbackAwareAppendIfEnabled')) {
      return;
    }

    $policy->fallbackAwareAppendIfEnabled('script-src', [$origin]);
    $policy->fallbackAwareAppendIfEnabled('script-src-elem', [$origin]);
    $policy->fallbackAwareAppendIfEnabled('connect-src', [$origin]);
  }

  /**
   * Checks whether the Trustlytics tracking script is attached to the response.
   *
   * @param array<string, mixed> $attachments
   *   The response attachments array.
   */
  private function hasTrustlyticsScript(array $attachments): bool {
    if (!isset($attachments['html_head']) || !is_array($attachments['html_head'])) {
      return FALSE;
    }

    foreach ($attachments['html_head'] as $item) {
      if (is_array($item) && ($item[1] ?? NULL) === 'trustlytics_tracking_script') {
        return TRUE;
      }
    }

    return FALSE;
  }

}
