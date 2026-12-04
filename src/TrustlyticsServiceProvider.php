<?php

declare(strict_types=1);

namespace Drupal\trustlytics;

use Drupal\Core\DependencyInjection\ContainerBuilder;
use Drupal\Core\DependencyInjection\ServiceProviderBase;
use Drupal\trustlytics\EventSubscriber\TrustlyticsCspSubscriber;
use Symfony\Component\DependencyInjection\Reference;

/**
 * Dynamically registers optional integrations with contributed modules.
 */
final class TrustlyticsServiceProvider extends ServiceProviderBase {

  /**
   * {@inheritdoc}
   */
  public function register(ContainerBuilder $container): void {
    if (!$container->hasParameter('container.modules')) {
      return;
    }

    $modules = $container->getParameter('container.modules');
    if (!is_array($modules) || !isset($modules['csp'])) {
      return;
    }

    // Automatically allow the Trustlytics origin when drupal/csp is enabled.
    $container->register('trustlytics.csp_subscriber', TrustlyticsCspSubscriber::class)
      ->addArgument(new Reference('config.factory'))
      ->addArgument(new Reference('trustlytics.domain_normalizer'))
      ->addTag('event_subscriber');
  }

}
