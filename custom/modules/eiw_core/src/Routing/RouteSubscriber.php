<?php

namespace Drupal\eiw_core\Routing;

use Drupal\Core\Routing\RouteSubscriberBase;
use Symfony\Component\Routing\RouteCollection;

/**
 * Puts /audit-wills on the admin theme without moving it under /admin.
 *
 * Marking the route itself "_admin_route" is what every /admin/* page
 * already relies on for this (core's AdminThemeNegotiator acts on that
 * option, not on the URL) - this just adds the same flag to one route
 * outside /admin, rather than reimplementing that negotiation in a
 * hook_custom_theme(), whose timing relative to routing isn't guaranteed.
 */
class RouteSubscriber extends RouteSubscriberBase {

  /**
   * {@inheritdoc}
   */
  protected function alterRoutes(RouteCollection $collection): void {
    if ($route = $collection->get('view.audit_wills.page_1')) {
      $route->setOption('_admin_route', TRUE);
    }
  }

}
