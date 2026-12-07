<?php

declare(strict_types=1);

namespace Drupal\trustlytics\Hook;

use Drupal\Core\Extension\ModuleExtensionList;
use Drupal\Core\Hook\Attribute\Hook;
use Drupal\Core\Routing\RouteMatchInterface;
use Drupal\Core\StringTranslation\StringTranslationTrait;
use Drupal\Core\Url;
use Drupal\trustlytics\Service\TrackingAttachmentBuilder;

/**
 * Hook implementations for the Trustlytics Analytics module.
 */
final class TrustlyticsHooks {

  use StringTranslationTrait;

  /**
   * Constructs a TrustlyticsHooks object.
   *
   * @param \Drupal\trustlytics\Service\TrackingAttachmentBuilder $trackingAttachmentBuilder
   *   The tracking attachment builder service.
   * @param \Drupal\Core\Extension\ModuleExtensionList $moduleExtensionList
   *   The module extension list.
   */
  public function __construct(
    private readonly TrackingAttachmentBuilder $trackingAttachmentBuilder,
    private readonly ModuleExtensionList $moduleExtensionList,
  ) {}

  /**
   * Implements hook_page_attachments().
   */
  #[Hook('page_attachments')]
  public function pageAttachments(array &$attachments): void {
    $this->trackingAttachmentBuilder->attach($attachments);
  }

  /**
   * Implements hook_help().
   */
  #[Hook('help')]
  public function help(string $route_name, RouteMatchInterface $route_match): string {
    if ($route_name !== 'help.page.trustlytics') {
      return '';
    }

    $settings_url = Url::fromRoute('trustlytics.settings')->toString();

    $output = '<h3>' . $this->t('About') . '</h3>';
    $output .= '<p>' . $this->t('Trustlytics Analytics adds your cookieless Trustlytics tracking code to the <code>&lt;head&gt;</code> of your Drupal pages without editing Twig templates. Trustlytics counts visits without cookies, consent banners, or personal visitor data, and stores all data in the EU.') . '</p>';
    $output .= '<h3>' . $this->t('Setup') . '</h3>';
    $output .= '<ol>';
    $output .= '<li>' . $this->t('Copy the tracking snippet from your <a href=":url" target="_blank" rel="noopener noreferrer">Trustlytics account</a>.', [':url' => 'https://www.trustlytics.ch/en/index.html']) . '</li>';
    $output .= '<li>' . $this->t('Open the <a href=":settings">Trustlytics settings page</a>, paste the snippet, and save.', [':settings' => $settings_url]) . '</li>';
    $output .= '</ol>';

    return $output;
  }

  /**
   * Implements hook_locale_translation_projects_alter().
   */
  #[Hook('locale_translation_projects_alter')]
  public function localeTranslationProjectsAlter(array &$projects): void {
    // Ensure bundled translations are found regardless of whether the module
    // was placed in modules/contrib/trustlytics or modules/custom/trustlytics.
    if (!isset($projects['trustlytics'])) {
      return;
    }

    $module_path = $this->moduleExtensionList->getPath('trustlytics');
    $projects['trustlytics']['info']['interface translation server pattern'] = $module_path . '/translations/%language.po';
  }

}
