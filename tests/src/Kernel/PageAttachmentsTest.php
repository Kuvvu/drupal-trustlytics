<?php

declare(strict_types=1);

namespace Drupal\Tests\trustlytics\Kernel;

use Drupal\Core\Form\FormState;
use Drupal\Core\Routing\AdminContext;
use Drupal\Core\Routing\RouteMatchInterface;
use Drupal\KernelTests\KernelTestBase;
use Drupal\trustlytics\Form\TrustlyticsSettingsForm;
use Drupal\trustlytics\Service\TrackingAttachmentBuilder;
use Drupal\user\Entity\Role;
use Drupal\user\Entity\User;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * Tests the frontend <head> attachment, exclusions, and settings form.
 *
 * @group trustlytics
 */
#[RunTestsInSeparateProcesses]
final class PageAttachmentsTest extends KernelTestBase {

  /**
   * {@inheritdoc}
   */
  protected static $modules = [
    'system',
    'user',
    'trustlytics',
  ];

  /**
   * {@inheritdoc}
   */
  protected function setUp(): void {
    parent::setUp();
    $this->installEntitySchema('user');
    $this->installConfig(['user', 'trustlytics']);
  }

  /**
   * Invokes hook_page_attachments() through Drupal's module handler.
   *
   * @param array $attachments
   *   The page attachments render array.
   */
  private function invokePageAttachments(array &$attachments): void {
    $this->container->get('module_handler')->invokeAllWith(
      'page_attachments',
      static function (callable $hook, string $module) use (&$attachments): void {
        if ($module === 'trustlytics') {
          $hook($attachments);
        }
      }
    );
  }

  /**
   * Tests that no script is attached when no domain is configured yet.
   */
  public function testInactiveWithoutDomain(): void {
    $attachments = [];
    $this->invokePageAttachments($attachments);

    $this->assertArrayNotHasKey('#attached', $attachments);
    $this->assertContains('config:trustlytics.settings', $attachments['#cache']['tags'] ?? []);
  }

  /**
   * Tests that no script is attached when tracking is disabled.
   */
  public function testDisabledDoesNotAttachScript(): void {
    $this->config('trustlytics.settings')
      ->set('domain', 'example.ch')
      ->set('enabled', FALSE)
      ->save();

    $attachments = [
      '#cache' => [
        'contexts' => ['session.exists'],
      ],
    ];
    $this->invokePageAttachments($attachments);

    $this->assertArrayNotHasKey('#attached', $attachments);
    $this->assertContains('config:trustlytics.settings', $attachments['#cache']['tags'] ?? []);
    $this->assertContains('session.exists', $attachments['#cache']['contexts'] ?? []);
    $this->assertNotContains('route.name', $attachments['#cache']['contexts'] ?? []);
    $this->assertNotContains('user.roles', $attachments['#cache']['contexts'] ?? []);
  }

  /**
   * Tests script attachment for anonymous visitors once a domain is saved.
   */
  public function testAnonymousFrontendAttachment(): void {
    $this->config('trustlytics.settings')
      ->set('domain', 'example.ch')
      ->set('enabled', TRUE)
      ->save();

    // Seed existing cache metadata (e.g. from big_pipe) to ensure merging.
    $attachments = [
      '#cache' => [
        'contexts' => ['session.exists'],
        'tags' => ['existing_module:tag'],
      ],
    ];
    $this->invokePageAttachments($attachments);

    $head_items = $attachments['#attached']['html_head'] ?? [];
    $this->assertCount(1, $head_items);
    $this->assertSame('trustlytics_tracking_script', $head_items[0][1]);
    $this->assertSame('script', $head_items[0][0]['#tag']);
    $this->assertSame([
      'defer' => TRUE,
      'data-domain' => 'example.ch',
      'src' => 'https://app.trustlytics.ch/tl.js',
    ], $head_items[0][0]['#attributes']);

    $this->assertContains('existing_module:tag', $attachments['#cache']['tags'] ?? []);
    $this->assertContains('config:trustlytics.settings', $attachments['#cache']['tags'] ?? []);
    $this->assertContains('session.exists', $attachments['#cache']['contexts'] ?? []);
    $this->assertContains('route.name', $attachments['#cache']['contexts'] ?? []);
  }

  /**
   * Tests that administration routes are excluded from tracking.
   */
  public function testAdminRouteDoesNotAttachScript(): void {
    $this->config('trustlytics.settings')
      ->set('domain', 'example.ch')
      ->set('enabled', TRUE)
      ->set('excluded_roles', [])
      ->save();

    $admin_context = $this->createMock(AdminContext::class);
    $admin_context->method('isAdminRoute')->willReturn(TRUE);

    $route_match = $this->createMock(RouteMatchInterface::class);
    $route_match->method('getRouteName')->willReturn('trustlytics.settings');

    $builder = new TrackingAttachmentBuilder(
      $this->container->get('config.factory'),
      $admin_context,
      $route_match,
      $this->container->get('current_user'),
      $this->container->get('trustlytics.domain_normalizer'),
    );

    $attachments = [];
    $builder->attach($attachments);

    $this->assertArrayNotHasKey('#attached', $attachments);
    $this->assertContains('config:trustlytics.settings', $attachments['#cache']['tags'] ?? []);
    $this->assertContains('route.name', $attachments['#cache']['contexts'] ?? []);
  }

  /**
   * Tests that content preview routes are excluded from tracking.
   */
  public function testPreviewRouteDoesNotAttachScript(): void {
    $this->config('trustlytics.settings')
      ->set('domain', 'example.ch')
      ->set('enabled', TRUE)
      ->set('excluded_roles', [])
      ->save();

    $admin_context = $this->createMock(AdminContext::class);
    $admin_context->method('isAdminRoute')->willReturn(FALSE);

    $route_match = $this->createMock(RouteMatchInterface::class);
    $route_match->method('getRouteName')->willReturn('entity.node.preview');

    $builder = new TrackingAttachmentBuilder(
      $this->container->get('config.factory'),
      $admin_context,
      $route_match,
      $this->container->get('current_user'),
      $this->container->get('trustlytics.domain_normalizer'),
    );

    $attachments = [];
    $builder->attach($attachments);

    $this->assertArrayNotHasKey('#attached', $attachments);
    $this->assertContains('config:trustlytics.settings', $attachments['#cache']['tags'] ?? []);
    $this->assertContains('route.name', $attachments['#cache']['contexts'] ?? []);
  }

  /**
   * Tests that excluded roles do not receive the tracking script.
   */
  public function testExcludedRoleDoesNotAttachScript(): void {
    Role::create([
      'id' => 'administrator',
      'label' => 'Administrator',
    ])->save();

    $admin_user = User::create([
      'name' => 'admin_editor',
      'status' => 1,
      'roles' => ['administrator'],
    ]);
    $admin_user->save();

    $this->container->get('current_user')->setAccount($admin_user);

    $this->config('trustlytics.settings')
      ->set('domain', 'example.ch')
      ->set('enabled', TRUE)
      ->set('excluded_roles', ['administrator'])
      ->save();

    $attachments = [];
    $this->invokePageAttachments($attachments);

    $this->assertArrayNotHasKey('#attached', $attachments);
    $this->assertContains('user.roles', $attachments['#cache']['contexts'] ?? []);
  }

  /**
   * Tests saving settings via TrustlyticsSettingsForm and #config_target.
   */
  public function testSettingsFormConfigTargetSubmission(): void {
    Role::create([
      'id' => 'administrator',
      'label' => 'Administrator',
    ])->save();

    $form_builder = $this->container->get('form_builder');
    $form_state = (new FormState())->setValues([
      'tracking_code' => '<script defer data-domain="WWW.KUVVU.CH" src="https://app.trustlytics.ch/tl.js"></script>',
      'enabled' => 1,
      'excluded_roles' => [
        'administrator' => 'administrator',
      ],
    ]);

    $form_builder->submitForm(TrustlyticsSettingsForm::class, $form_state);
    $this->assertSame([], array_map('strval', $form_state->getErrors()));

    $config = $this->config('trustlytics.settings');
    $this->assertSame('kuvvu.ch', $config->get('domain'));
    $this->assertTrue($config->get('enabled'));
    $this->assertSame(['administrator'], $config->get('excluded_roles'));

    // Verify the form builds with the saved domain formatted as a snippet.
    $built_form = $form_builder->getForm(TrustlyticsSettingsForm::class);
    $this->assertSame(
      '<script defer data-domain="kuvvu.ch" src="https://app.trustlytics.ch/tl.js"></script>',
      $built_form['code_card']['tracking_code']['#default_value']
    );
  }

  /**
   * Tests hook_help() via the autowired TrustlyticsHooks service.
   */
  public function testHelpHook(): void {
    $route_match = $this->createMock(RouteMatchInterface::class);
    $output = $this->container->get('module_handler')->invoke(
      'trustlytics',
      'help',
      ['help.page.trustlytics', $route_match]
    );
    $this->assertIsString($output);
    $this->assertStringContainsString('Trustlytics Analytics', $output);
    $this->assertStringContainsString('/admin/config/services/trustlytics', $output);
  }

}
