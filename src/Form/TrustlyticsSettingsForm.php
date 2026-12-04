<?php

declare(strict_types=1);

namespace Drupal\trustlytics\Form;

use Drupal\Component\Utility\Html;
use Drupal\Component\Utility\UrlHelper;
use Drupal\Core\Config\ConfigFactoryInterface;
use Drupal\Core\Config\TypedConfigManagerInterface;
use Drupal\Core\Entity\EntityTypeManagerInterface;
use Drupal\Core\Extension\ModuleExtensionList;
use Drupal\Core\File\FileUrlGeneratorInterface;
use Drupal\Core\Form\ConfigFormBase;
use Drupal\Core\Form\FormStateInterface;
use Drupal\Core\Session\AccountInterface;
use Drupal\trustlytics\Service\DomainNormalizer;
use Symfony\Component\DependencyInjection\ContainerInterface;

/**
 * Configuration form for Trustlytics Analytics settings.
 */
final class TrustlyticsSettingsForm extends ConfigFormBase {

  /**
   * Constructs a TrustlyticsSettingsForm object.
   *
   * @param \Drupal\Core\Config\ConfigFactoryInterface $config_factory
   *   The factory for configuration objects.
   * @param \Drupal\Core\Config\TypedConfigManagerInterface $typed_config_manager
   *   The typed config manager.
   * @param \Drupal\trustlytics\Service\DomainNormalizer $domainNormalizer
   *   The domain normalizer service.
   * @param \Drupal\Core\Entity\EntityTypeManagerInterface $entityTypeManager
   *   The entity type manager.
   * @param \Drupal\Core\Extension\ModuleExtensionList $moduleExtensionList
   *   The module extension list.
   * @param \Drupal\Core\File\FileUrlGeneratorInterface $fileUrlGenerator
   *   The file URL generator.
   */
  public function __construct(
    ConfigFactoryInterface $config_factory,
    TypedConfigManagerInterface $typed_config_manager,
    private readonly DomainNormalizer $domainNormalizer,
    private readonly EntityTypeManagerInterface $entityTypeManager,
    private readonly ModuleExtensionList $moduleExtensionList,
    private readonly FileUrlGeneratorInterface $fileUrlGenerator,
  ) {
    parent::__construct($config_factory, $typed_config_manager);
  }

  /**
   * {@inheritdoc}
   */
  public static function create(ContainerInterface $container): self {
    return new self(
      $container->get('config.factory'),
      $container->get('config.typed'),
      $container->get('trustlytics.domain_normalizer'),
      $container->get('entity_type.manager'),
      $container->get('extension.list.module'),
      $container->get('file_url_generator'),
    );
  }

  /**
   * {@inheritdoc}
   */
  public function getFormId(): string {
    return 'trustlytics_settings_form';
  }

  /**
   * {@inheritdoc}
   */
  protected function getEditableConfigNames(): array {
    return ['trustlytics.settings'];
  }

  /**
   * {@inheritdoc}
   */
  public function buildForm(array $form, FormStateInterface $form_state): array {
    // Use override-aware config for displaying live status (e.g. settings.php),
    // and editable config for form default values.
    $effective_config = $this->configFactory()->get('trustlytics.settings');
    $editable_config = $this->config('trustlytics.settings');

    $stored_domain = $this->domainNormalizer->normalizeDomain((string) ($editable_config->get('domain') ?? ''));
    $effective_domain = $this->domainNormalizer->normalizeDomain((string) ($effective_config->get('domain') ?? ''));
    $effective_enabled = (bool) $effective_config->get('enabled');
    $script_url = $this->domainNormalizer->sanitizeScriptUrl((string) ($editable_config->get('script_url') ?? ''));
    if ($script_url === '') {
      $script_url = DomainNormalizer::DEFAULT_SCRIPT_URL;
    }

    $logo_rel_path = $this->moduleExtensionList->getPath('trustlytics') . '/images/trustlytics-logo.svg';
    $logo_url = $this->fileUrlGenerator->generateString($logo_rel_path);

    $form['#attached']['library'][] = 'trustlytics/admin';
    $form['#attributes']['class'][] = 'trustlytics-wrap';

    // Brand header.
    $form['header'] = [
      '#type' => 'container',
      '#attributes' => ['class' => ['trustlytics-header']],
      'logo' => [
        '#type' => 'html_tag',
        '#tag' => 'img',
        '#attributes' => [
          'class' => ['trustlytics-logo'],
          'src' => $logo_url,
          'alt' => (string) $this->t('Trustlytics Analytics'),
        ],
      ],
      'text' => [
        '#type' => 'container',
        '#attributes' => ['class' => ['trustlytics-header-text']],
        'title' => [
          '#type' => 'html_tag',
          '#tag' => 'h2',
          '#value' => (string) $this->t('Trustlytics Analytics'),
          '#attributes' => ['class' => ['trustlytics-title']],
        ],
        'tagline' => [
          '#type' => 'html_tag',
          '#tag' => 'p',
          '#value' => (string) $this->t('Web analytics that tells you what to do'),
          '#attributes' => ['class' => ['trustlytics-tagline']],
        ],
      ],
    ];

    // Status card.
    $form['status_card'] = [
      '#type' => 'container',
      '#attributes' => ['class' => ['trustlytics-card']],
    ];

    if ($effective_domain !== '' && $effective_enabled) {
      $badge_class = 'trustlytics-badge--on';
      $badge_label = $this->t('Active');
      $status_markup = $this->t('Tracking is running for <strong>@domain</strong>', [
        '@domain' => $effective_domain,
      ]);
    }
    elseif ($effective_domain !== '' && !$effective_enabled) {
      $badge_class = 'trustlytics-badge--paused';
      $badge_label = $this->t('Paused');
      $status_markup = $this->t('Tracking is paused for <strong>@domain</strong> (disabled below or via settings.php).', [
        '@domain' => $effective_domain,
      ]);
    }
    else {
      $badge_class = 'trustlytics-badge--off';
      $badge_label = $this->t('Inactive');
      $status_markup = $this->t('No tracking code saved yet. Paste yours below and Trustlytics will count visits on every page automatically.');
    }

    $form['status_card']['status'] = [
      '#type' => 'container',
      '#attributes' => ['class' => ['trustlytics-status']],
      'badge' => [
        '#type' => 'html_tag',
        '#tag' => 'span',
        '#value' => (string) $badge_label,
        '#attributes' => ['class' => ['trustlytics-badge', $badge_class]],
      ],
      'text' => [
        '#type' => 'html_tag',
        '#tag' => 'span',
        '#value' => (string) $status_markup,
        '#attributes' => ['class' => ['trustlytics-status-text']],
      ],
    ];

    if ($effective_domain === '') {
      $signup_url = (string) $this->t('https://www.trustlytics.ch/en/index.html');
      $form['status_card']['signup'] = [
        '#type' => 'html_tag',
        '#tag' => 'p',
        '#value' => (string) $this->t('New to Trustlytics? <a href=":url" target="_blank" rel="noopener noreferrer">@link_text</a>.', [
          ':url' => $signup_url,
          '@link_text' => $this->t('Try it free for 30 days'),
        ]),
        '#attributes' => ['class' => ['trustlytics-signup']],
      ];
    }

    // Tracking snippet input card.
    $reconstructed_snippet = $stored_domain !== ''
      ? sprintf('<script defer data-domain="%s" src="%s"></script>', $stored_domain, $script_url)
      : '';

    $example_snippet = Html::escape('<script defer data-domain="YOUR-DOMAIN.CH" src="https://app.trustlytics.ch/tl.js"></script>');

    $form['code_card'] = [
      '#type' => 'container',
      '#attributes' => ['class' => ['trustlytics-card']],
      'heading' => [
        '#type' => 'html_tag',
        '#tag' => 'h3',
        '#value' => (string) $this->t('Add your tracking code'),
        '#attributes' => ['class' => ['trustlytics-card-title']],
      ],
      'help' => [
        '#type' => 'html_tag',
        '#tag' => 'p',
        '#value' => (string) $this->t('Copy your tracking code from your Trustlytics settings and paste it below. It looks like this:'),
        '#attributes' => ['class' => ['trustlytics-help']],
      ],
      'example' => [
        '#markup' => '<pre class="trustlytics-snippet-example">' . $example_snippet . '</pre>',
      ],
      'tracking_code' => [
        '#type' => 'textarea',
        '#title' => $this->t('Trustlytics tracking code'),
        '#title_display' => 'invisible',
        '#default_value' => $reconstructed_snippet,
        '#rows' => 4,
        '#attributes' => [
          'class' => ['trustlytics-textarea'],
          'placeholder' => '<script defer data-domain="your-domain.ch" src="https://app.trustlytics.ch/tl.js"></script>',
          'spellcheck' => 'false',
        ],
        '#description' => $this->t('Paste the complete tracking code from your Trustlytics account, or enter your domain directly (for example example.ch). Leave empty to remove the saved domain.'),
      ],
    ];

    // Tracking options card (enable toggle + excluded roles).
    $role_options = [];
    /** @var \Drupal\user\RoleInterface[] $roles */
    $roles = $this->entityTypeManager->getStorage('user_role')->loadMultiple();
    foreach ($roles as $role_id => $role) {
      if ($role_id === AccountInterface::ANONYMOUS_ROLE) {
        continue;
      }
      $role_options[$role_id] = $role->label();
    }

    $configured_roles = $editable_config->get('excluded_roles');
    $default_roles = is_array($configured_roles)
      ? array_values(array_intersect($configured_roles, array_keys($role_options)))
      : [];

    $form['options_card'] = [
      '#type' => 'container',
      '#attributes' => ['class' => ['trustlytics-card']],
      'heading' => [
        '#type' => 'html_tag',
        '#tag' => 'h3',
        '#value' => (string) $this->t('Tracking options'),
        '#attributes' => ['class' => ['trustlytics-card-title']],
      ],
      'enabled' => [
        '#type' => 'checkbox',
        '#title' => $this->t('Enable tracking on this site'),
        '#default_value' => (bool) $editable_config->get('enabled'),
        '#description' => $this->t('Uncheck to temporarily pause tracking (for example on local or staging environments) without removing your domain.'),
      ],
      'excluded_roles' => [
        '#type' => 'checkboxes',
        '#title' => $this->t('Do not count visits from these user roles'),
        '#options' => $role_options,
        '#default_value' => $default_roles,
        '#description' => $this->t('Visits from selected roles will not load the tracking script. Administration pages and content previews are always excluded automatically.'),
      ],
    ];

    // Submit button inside options/form flow.
    $form['actions'] = [
      '#type' => 'actions',
      '#attributes' => ['class' => ['trustlytics-actions']],
      'submit' => [
        '#type' => 'submit',
        '#value' => $this->t('Save changes'),
        '#button_type' => 'primary',
        '#attributes' => ['class' => ['trustlytics-button']],
      ],
    ];

    // Privacy note & footer.
    $raw_privacy_url = (string) $this->t('https://www.trustlytics.ch/en/privacy-policy.html');
    $safe_privacy_url = UrlHelper::stripDangerousProtocols($raw_privacy_url);
    $form['privacy_card'] = [
      '#type' => 'container',
      '#attributes' => ['class' => ['trustlytics-card', 'trustlytics-card--muted']],
      'note' => [
        '#type' => 'html_tag',
        '#tag' => 'p',
        '#value' => (string) $this->t('This module does one thing: it adds your tracking code to every page automatically and sends no data itself. Trustlytics counts visits without cookies, consent banners, or personal visitor data. All data is stored in the EU.'),
        '#attributes' => ['class' => ['trustlytics-fineprint']],
      ],
      'policy' => [
        '#type' => 'html_tag',
        '#tag' => 'p',
        '#value' => '<a href="' . Html::escape($safe_privacy_url) . '" target="_blank" rel="noopener noreferrer">' . Html::escape((string) $this->t('Trustlytics Privacy Policy')) . '</a>',
        '#attributes' => ['class' => ['trustlytics-fineprint']],
      ],
    ];

    $form['footer'] = [
      '#type' => 'html_tag',
      '#tag' => 'footer',
      '#value' => (string) $this->t('© @years Kuvvu GmbH, Trustlytics by Kuvvu.', [
        '@years' => '2023–' . gmdate('Y'),
      ]),
      '#attributes' => ['class' => ['trustlytics-footer']],
    ];

    return $form;
  }

  /**
   * {@inheritdoc}
   */
  public function validateForm(array &$form, FormStateInterface $form_state): void {
    parent::validateForm($form, $form_state);

    $raw_code = trim((string) $form_state->getValue('tracking_code'));
    if ($raw_code === '') {
      $form_state->set('normalized_domain', '');
      return;
    }

    $domain = $this->domainNormalizer->extractDomain($raw_code);
    if ($domain === '') {
      $form_state->setErrorByName(
        'tracking_code',
        $this->t('We could not find a valid domain in that code. Please copy the full tracking code from your Trustlytics account and paste it again.')
      );
      return;
    }

    $form_state->set('normalized_domain', $domain);
  }

  /**
   * {@inheritdoc}
   */
  public function submitForm(array &$form, FormStateInterface $form_state): void {
    $domain = (string) ($form_state->get('normalized_domain') ?? '');
    $enabled = (bool) $form_state->getValue('enabled');

    $raw_roles = $form_state->getValue('excluded_roles');
    $excluded_roles = is_array($raw_roles)
      ? array_values(array_filter($raw_roles, static fn(mixed $v): bool => is_string($v) && $v !== ''))
      : [];

    $this->config('trustlytics.settings')
      ->set('domain', $domain)
      ->set('enabled', $enabled)
      ->set('excluded_roles', $excluded_roles)
      ->save();

    if ($domain === '') {
      $this->messenger()->addStatus($this->t('Saved. The tracking code has been removed and tracking is now inactive.'));
    }
    elseif ($enabled) {
      $this->messenger()->addStatus($this->t('Saved. Trustlytics is now counting visits for @domain.', [
        '@domain' => $domain,
      ]));
    }
    else {
      $this->messenger()->addStatus($this->t('Saved. Domain @domain is stored, and tracking is currently paused.', [
        '@domain' => $domain,
      ]));
    }
  }

}
