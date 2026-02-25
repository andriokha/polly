<?php

declare(strict_types=1);

namespace Drupal\Tests\polly\Kernel;

use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Ultra basic smoke test of the settings forms.
 */
class SettingsFormsTest extends PollyKernelTestBase {

  /**
   * {@inheritdoc}
   */
  protected static bool $mockClientFactory = FALSE;

  /**
   * Confirm access is denied for anonymous users.
   */
  public function testSettingsFormAnon(): void {
    $http_kernel = $this->container->get('http_kernel');

    $request = Request::create('/admin/config/services/aws/polly');
    $response = $http_kernel->handle($request);
    $this->assertEquals(Response::HTTP_FORBIDDEN, $response->getStatusCode());

    $request = Request::create('/admin/config/services/aws/polly/lexicons');
    $response = $http_kernel->handle($request);
    $this->assertEquals(Response::HTTP_FORBIDDEN, $response->getStatusCode());

    $request = Request::create('/admin/config/services/aws/polly/voices');
    $response = $http_kernel->handle($request);
    $this->assertEquals(Response::HTTP_FORBIDDEN, $response->getStatusCode());
  }

  /**
   * Confirm access is allowed for admin users, and that a message is shown
   */
  public function testSettingsFormNoClient(): void {
    $this->drupalSetUpCurrentUser([], ['administer polly']);
    $http_kernel = $this->container->get('http_kernel');

    $request = Request::create('/admin/config/services/aws/polly');
    $response = $http_kernel->handle($request);
    $this->assertEquals(Response::HTTP_OK, $response->getStatusCode());

    $request = Request::create('/admin/config/services/aws/polly/voices');
    $response = $http_kernel->handle($request);
    $this->assertEquals(Response::HTTP_OK, $response->getStatusCode());
    $this->assertStringContainsString('before you can configure Polly voices', $response->getContent());

    $request = Request::create('/admin/config/services/aws/polly/lexicons');
    $response = $http_kernel->handle($request);
    $this->assertEquals(Response::HTTP_OK, $response->getStatusCode());
    $this->assertStringContainsString('before you can configure Polly lexicons', $response->getContent());
  }

}
