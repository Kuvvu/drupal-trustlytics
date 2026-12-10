<?php

declare(strict_types=1);

namespace Drupal\trustlytics\Form;

use Drupal\Component\Datetime\TimeInterface;
use Drupal\Component\Render\FormattableMarkup;
use Drupal\Core\Config\ConfigFactoryInterface;
use Drupal\Core\Config\TypedConfigManagerInterface;
use Drupal\Core\Entity\EntityTypeManagerInterface;
use Drupal\Core\Extension\ModuleExtensionList;
use Drupal\Core\File\FileUrlGeneratorInterface;
use Drupal\Core\Form\ConfigFormBase;
use Drupal\Core\Form\ConfigTarget;
use Drupal\Core\Form\FormStateInterface;
use Drupal\Core\Form\RedundantEditableConfigNamesTrait;
use Drupal\Core\Language\LanguageManagerInterface;
use Drupal\Core\Link;
use Drupal\Core\Session\AccountInterface;
use Drupal\Core\StringTranslation\TranslationInterface;
use Drupal\Core\Url;
use Drupal\trustlytics\Service\DomainNormalizer;
use Symfony\Component\DependencyInjection\ContainerInterface;

/**
 * Configuration form for Trustlytics Analytics settings.
 */
final class TrustlyticsSettingsForm extends ConfigFormBase {

  use RedundantEditableConfigNamesTrait;

  public function __construct(
    ConfigFactoryInterface $config_factory,
    TypedConfigManagerInterface $typed_config_manager,
    protected DomainNormalizer $domainNormalizer,
    protected EntityTypeManagerInterface $entityTypeManager,
    protected ModuleExtensionList $moduleExtensionList,
    protected FileUrlGeneratorInterface $fileUrlGenerator,
    protected LanguageManagerInterface $languageManager,
    protected TimeInterface $time,
    TranslationInterface $stringTranslation,
  ) {
    parent::__construct($config_factory, $typed_config_manager);
    $this->setStringTranslation($stringTranslation);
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
      $container->get('language_manager'),
      $container->get('datetime.time'),
      $container->get('string_translation'),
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
  public function buildForm(array $form, FormStateInterface $form_state): array {
    // Use override-aware config for displaying live status (e.g. settings.php).
    $effective_config = $this->configFactory()->get('trustlytics.settings');
    $effective_domain = $this->domainNormalizer->normalizeDomain((string) ($effective_config->get('domain') ?? ''));
    $effective_enabled = (bool) $effective_config->get('enabled');

    $logo_rel_path = $this->moduleExtensionList->getPath('trustlytics') . '/images/trustlytics-logo.png';
    $logo_url = $this->fileUrlGenerator->generateString($logo_rel_path);

    $form['#attached']['library'][] = 'trustlytics/admin';
    $form['#attributes']['class'][] = 'trustlytics-wrap';

    // Brand header.
    $form['header'] = [
      '#type' => 'container',
      '#weight' => 10,
      '#attributes' => ['class' => ['trustlytics-header']],
      'logo' => [
        '#type' => 'html_tag',
        '#tag' => 'img',
        '#attributes' => [
          'class' => ['trustlytics-logo'],
          'src' => $logo_url,
          'alt' => $this->t('Trustlytics Analytics'),
        ],
      ],
      'text' => [
        '#type' => 'container',
        '#attributes' => ['class' => ['trustlytics-header-text']],
        'title' => [
          '#type' => 'html_tag',
          '#tag' => 'h2',
          '#value' => $this->t('Trustlytics Analytics'),
          '#attributes' => ['class' => ['trustlytics-title']],
        ],
        'tagline' => [
          '#type' => 'html_tag',
          '#tag' => 'p',
          '#value' => $this->t('Web analytics that tells you what to do'),
          '#attributes' => ['class' => ['trustlytics-tagline']],
        ],
      ],
    ];

    // Status card.
    $form['status_card'] = [
      '#type' => 'container',
      '#weight' => 20,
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
        '#value' => $badge_label,
        '#attributes' => ['class' => ['trustlytics-badge', $badge_class]],
      ],
      'text' => [
        '#type' => 'html_tag',
        '#tag' => 'span',
        '#value' => $status_markup,
        '#attributes' => ['class' => ['trustlytics-status-text']],
      ],
    ];

    if ($effective_domain === '') {
      $signup_url = Url::fromUri($this->getHomepageUrl());
      $form['status_card']['signup'] = [
        '#type' => 'html_tag',
        '#tag' => 'p',
        '#value' => $this->t('New to Trustlytics? <a href=":url" target="_blank" rel="noopener noreferrer">Try it free for 30 days</a>.', [
          ':url' => $signup_url->toString(),
        ]),
        '#attributes' => ['class' => ['trustlytics-signup']],
      ];
    }

    // Tracking snippet input card.
    $form['code_card'] = [
      '#type' => 'container',
      '#weight' => 30,
      '#attributes' => ['class' => ['trustlytics-card']],
      'heading' => [
        '#type' => 'html_tag',
        '#tag' => 'h3',
        '#value' => $this->t('Add your tracking code'),
        '#attributes' => ['class' => ['trustlytics-card-title']],
      ],
      'help' => [
        '#type' => 'html_tag',
        '#tag' => 'p',
        '#value' => $this->t('Copy your tracking code from your Trustlytics settings and paste it below. It looks like this:'),
        '#attributes' => ['class' => ['trustlytics-help']],
      ],
      'example' => [
        '#type' => 'html_tag',
        '#tag' => 'pre',
        '#attributes' => ['class' => ['trustlytics-snippet-example']],
        'code' => [
          '#plain_text' => '<script defer data-domain="YOUR-DOMAIN.CH" src="https://app.trustlytics.ch/tl.js"></script>',
        ],
      ],
      'tracking_code' => [
        '#type' => 'textarea',
        '#title' => $this->t('Trustlytics tracking code'),
        '#title_display' => 'invisible',
        '#config_target' => new ConfigTarget(
          'trustlytics.settings',
          'domain',
          fromConfig: [$this, 'domainToSnippet'],
          toConfig: [$this, 'snippetToDomain'],
        ),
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

    $form['options_card'] = [
      '#type' => 'container',
      '#weight' => 40,
      '#attributes' => ['class' => ['trustlytics-card']],
      'heading' => [
        '#type' => 'html_tag',
        '#tag' => 'h3',
        '#value' => $this->t('Tracking options'),
        '#attributes' => ['class' => ['trustlytics-card-title']],
      ],
      'enabled' => [
        '#type' => 'checkbox',
        '#title' => $this->t('Enable tracking on this site'),
        '#config_target' => 'trustlytics.settings:enabled',
        '#description' => $this->t('Uncheck to temporarily pause tracking (for example on local or staging environments) without removing your domain.'),
      ],
      'excluded_roles' => [
        '#type' => 'checkboxes',
        '#title' => $this->t('Do not count visits from these user roles'),
        '#options' => $role_options,
        '#config_target' => new ConfigTarget(
          'trustlytics.settings',
          'excluded_roles',
          toConfig: [self::class, 'filterExcludedRoles'],
        ),
        '#description' => $this->t('Visits from selected roles will not load the tracking script. Administration pages and content previews are always excluded automatically.'),
      ],
    ];

    // Privacy note & footer.
    $privacy_url = Url::fromUri($this->getPrivacyPolicyUrl(), [
      'attributes' => [
        'target' => '_blank',
        'rel' => 'noopener noreferrer',
      ],
    ]);
    $form['privacy_card'] = [
      '#type' => 'container',
      '#weight' => 60,
      '#attributes' => ['class' => ['trustlytics-card', 'trustlytics-card--muted']],
      'note' => [
        '#type' => 'html_tag',
        '#tag' => 'p',
        '#value' => $this->t('This module does one thing: it adds your tracking code to every page automatically and sends no data itself. Trustlytics counts visits without cookies, consent banners, or personal visitor data. All data is stored in the EU.'),
        '#attributes' => ['class' => ['trustlytics-fineprint']],
      ],
      'policy' => [
        '#type' => 'html_tag',
        '#tag' => 'p',
        '#attributes' => ['class' => ['trustlytics-fineprint']],
        'link' => Link::fromTextAndUrl($this->t('Trustlytics Privacy Policy'), $privacy_url)->toRenderable(),
      ],
    ];

    $current_year = gmdate('Y', $this->time->getRequestTime());
    $form['footer'] = [
      '#type' => 'html_tag',
      '#tag' => 'footer',
      '#weight' => 70,
      '#value' => $this->t('© @years Kuvvu GmbH, Trustlytics by Kuvvu.', [
        '@years' => '2023–' . $current_year,
      ]),
      '#attributes' => ['class' => ['trustlytics-footer']],
    ];

    $form = parent::buildForm($form, $form_state);
    $form['actions']['#weight'] = 50;
    $form['actions']['#attributes']['class'][] = 'trustlytics-actions';
    $form['actions']['submit']['#value'] = $this->t('Save changes');
    $form['actions']['submit']['#attributes']['class'][] = 'trustlytics-button';

    return $form;
  }

  /**
   * {@inheritdoc}
   */
  public function validateForm(array &$form, FormStateInterface $form_state): void {
    $raw_code = trim((string) $form_state->getValue('tracking_code'));
    if ($raw_code !== '' && $this->domainNormalizer->extractDomain($raw_code) === '') {
      if ($this->domainNormalizer->requiresIntlExtension($raw_code)) {
        $form_state->setErrorByName(
          'tracking_code',
          $this->t('Internationalized (IDN) domains such as müller.ch require the PHP intl extension on the server. Enable ext-intl or enter the Punycode domain (for example xn--mller-kva.ch) directly.')
        );
      }
      else {
        $form_state->setErrorByName(
          'tracking_code',
          $this->t('We could not find a valid domain in that code. Please copy the full tracking code from your Trustlytics account and paste it again.')
        );
      }
    }

    parent::validateForm($form, $form_state);
  }

  /**
   * Formats a stored domain as a display snippet for the form textarea.
   *
   * @param mixed $domain
   *   The stored domain value from configuration.
   *
   * @return string
   *   A reconstructed `<script>` tag, or an empty string if unset.
   */
  public function domainToSnippet(mixed $domain): string {
    $normalized = $this->domainNormalizer->normalizeDomain((string) ($domain ?? ''));
    if ($normalized === '') {
      return '';
    }

    return FormattableMarkup::placeholderFormat(
      '<script defer data-domain="@domain" src="@src"></script>',
      [
        '@domain' => $normalized,
        '@src' => DomainNormalizer::DEFAULT_SCRIPT_URL,
      ]
    );
  }

  /**
   * Extracts and normalizes a domain from the submitted textarea value.
   *
   * @param mixed $value
   *   The raw tracking snippet or domain submitted in the form.
   *
   * @return string
   *   The normalized ASCII/Punycode domain, or an empty string if empty.
   */
  public function snippetToDomain(mixed $value): string {
    return $this->domainNormalizer->extractDomain((string) ($value ?? ''));
  }

  /**
   * Filters unchecked role values from the checkboxes form element.
   *
   * @param mixed $value
   *   The submitted checkboxes value.
   *
   * @return string[]
   *   A sequential list of selected role machine names.
   */
  public static function filterExcludedRoles(mixed $value): array {
    if (!is_array($value)) {
      return [];
    }

    return array_values(array_filter(
      $value,
      static fn(mixed $role_id): bool => is_string($role_id) && $role_id !== ''
    ));
  }

  /**
   * Returns the Trustlytics homepage URL matching the active UI language.
   */
  private function getHomepageUrl(): string {
    return match ($this->languageManager->getCurrentLanguage()->getId()) {
      'de' => 'https://www.trustlytics.ch/',
      'fr' => 'https://www.trustlytics.ch/fr/index.html',
      'it' => 'https://www.trustlytics.ch/it/index.html',
      default => 'https://www.trustlytics.ch/en/index.html',
    };
  }

  /**
   * Returns the Trustlytics privacy policy URL matching the active UI language.
   */
  private function getPrivacyPolicyUrl(): string {
    return match ($this->languageManager->getCurrentLanguage()->getId()) {
      'de' => 'https://www.trustlytics.ch/datenschutz.html',
      'fr' => 'https://www.trustlytics.ch/fr/protection-des-donnes.html',
      'it' => 'https://www.trustlytics.ch/it/informativa-sulla-privacy.html',
      default => 'https://www.trustlytics.ch/en/privacy-policy.html',
    };
  }

}
