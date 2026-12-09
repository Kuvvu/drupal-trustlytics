<?php

declare(strict_types=1);

namespace Drupal\trustlytics\Service;

use Drupal\Core\Cache\CacheableMetadata;
use Drupal\Core\Config\ConfigFactoryInterface;
use Drupal\Core\Routing\AdminContext;
use Drupal\Core\Routing\RouteMatchInterface;
use Drupal\Core\Session\AccountProxyInterface;

/**
 * Attaches the Trustlytics tracking script and cache metadata to HTML pages.
 */
final class TrackingAttachmentBuilder {

  /**
   * Preview routes where visitor tracking must never run.
   */
  private const EXCLUDED_ROUTES = [
    'entity.node.preview',
    'entity.node.version_history',
  ];

  /**
   * Constructs a TrackingAttachmentBuilder service.
   *
   * @param \Drupal\Core\Config\ConfigFactoryInterface $configFactory
   *   The configuration factory.
   * @param \Drupal\Core\Routing\AdminContext $adminContext
   *   The route admin context service.
   * @param \Drupal\Core\Routing\RouteMatchInterface $routeMatch
   *   The current route match.
   * @param \Drupal\Core\Session\AccountProxyInterface $currentUser
   *   The current user proxy.
   * @param \Drupal\trustlytics\Service\DomainNormalizer $domainNormalizer
   *   The domain normalizer service.
   */
  public function __construct(
    private readonly ConfigFactoryInterface $configFactory,
    private readonly AdminContext $adminContext,
    private readonly RouteMatchInterface $routeMatch,
    private readonly AccountProxyInterface $currentUser,
    private readonly DomainNormalizer $domainNormalizer,
  ) {}

  /**
   * Attaches the Trustlytics `<script>` tag to `<head>` when applicable.
   *
   * @param array $attachments
   *   The page attachments render array passed to hook_page_attachments().
   */
  public function attach(array &$attachments): void {
    $config = $this->configFactory->get('trustlytics.settings');
    $cacheability = CacheableMetadata::createFromRenderArray($attachments)
      ->merge(CacheableMetadata::createFromObject($config));

    $enabled = (bool) $config->get('enabled');
    $domain = $this->domainNormalizer->normalizeDomain((string) ($config->get('domain') ?? ''));
    $script_url = $this->domainNormalizer->sanitizeScriptUrl((string) ($config->get('script_url') ?? ''));

    if (!$enabled || $domain === '' || $script_url === '') {
      $cacheability->applyTo($attachments);
      return;
    }

    // Never track Drupal administration routes or content previews.
    $cacheability->addCacheContexts(['route.name']);
    if ($this->adminContext->isAdminRoute() || $this->isPreviewRoute()) {
      $cacheability->applyTo($attachments);
      return;
    }

    // Respect excluded user roles (e.g. administrator, content_editor).
    $raw_roles = $config->get('excluded_roles');
    $excluded_roles = is_array($raw_roles)
      ? array_values(array_filter($raw_roles, static fn(mixed $r): bool => is_string($r) && $r !== ''))
      : [];

    if ($excluded_roles !== []) {
      $cacheability->addCacheContexts(['user.roles']);
      if (array_intersect($excluded_roles, $this->currentUser->getRoles()) !== []) {
        $cacheability->applyTo($attachments);
        return;
      }
    }

    $cacheability->applyTo($attachments);

    // Avoid duplicate attachment if another hook already added our key.
    if (isset($attachments['#attached']['html_head']) && is_array($attachments['#attached']['html_head'])) {
      foreach ($attachments['#attached']['html_head'] as $item) {
        if (is_array($item) && ($item[1] ?? NULL) === 'trustlytics_tracking_script') {
          return;
        }
      }
    }

    $attachments['#attached']['html_head'][] = [
      [
        '#type' => 'html_tag',
        '#tag' => 'script',
        '#attributes' => [
          'defer' => TRUE,
          'data-domain' => $domain,
          'src' => $script_url,
        ],
      ],
      'trustlytics_tracking_script',
    ];
  }

  /**
   * Checks whether the current request is a content preview route.
   */
  private function isPreviewRoute(): bool {
    $route_name = (string) $this->routeMatch->getRouteName();
    if ($route_name === '') {
      return FALSE;
    }

    if (in_array($route_name, self::EXCLUDED_ROUTES, TRUE)) {
      return TRUE;
    }

    return str_ends_with($route_name, '.preview');
  }

}
