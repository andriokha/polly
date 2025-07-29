<?php

declare(strict_types=1);

namespace Drupal\Tests\polly_synthesis_task\Functional;

use Drupal\Tests\BrowserTestBase;
use Drupal\Tests\polly_synthesis_task\Traits\SynthesisTaskEntityTestTrait;
use function iter\func\method;

/**
 * Tests admin UI functionality.
 */
class PollyAdminUiTest extends BrowserTestBase {

  use SynthesisTaskEntityTestTrait;

  /**
   * {@inheritdoc}
   */
  protected $defaultTheme = 'stark';

  /**
   * {@inheritdoc}
   */
  protected static $modules = [
    'views',
    'polly_synthesis_task',
  ];

  /**
   * {@inheritdoc}
   */
  protected function setUp(): void {
    parent::setUp();
    $this->container->get('config.factory')
      ->getEditable('polly_synthesis_task.settings')
      ->set('auto_delete_s3_object', FALSE)
      ->save();
  }

  /**
   * Tests the admin listing page.
   */
  public function testAdminUi(): void {
    $tasks = $this->createSynthesisTasks(10);
    array_map(method('save'), $tasks);

    // Check anonymous users can't access the listing or delete tasks.
    $this->drupalGet('/admin/content/speech-synthesis');
    $this->assertSession()->statusCodeEquals(403);

    $edit_url = $tasks[0]->toUrl('delete-form');
    $this->drupalGet($edit_url);
    $this->assertSession()->statusCodeEquals(403);

    // Check admin users can access the list and delete tasks.
    $admin = $this->createUser(['administer polly_synthesis_task entities']);
    $this->drupalLogin($admin);
    $this->drupalGet('/admin/content/speech-synthesis');

    $this->assertSession()->fieldExists('Task Status');
    $delete_links = $this->getSession()->getPage()->findAll('named', ['link', 'Delete']);
    $this->assertCount(10, $delete_links);

    // Click a delete link.
    $delete_links[0]->click();
    $this->assertSession()->pageTextContains('Are you sure you want to delete');
    $this->getSession()->getPage()->pressButton('Delete');

    // Confirm there's now one less delete link.
    $delete_links = $this->getSession()->getPage()->findAll('named', ['link', 'Delete']);
    $this->assertCount(9, $delete_links);
  }

}
