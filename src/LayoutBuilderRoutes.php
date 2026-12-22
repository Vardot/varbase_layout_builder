<?php

namespace Drupal\varbase_layout_builder;

/**
 * Route checks used by Varbase Layout Builder.
 */
class LayoutBuilderRoutes {

  /**
   * Returns true if the current route is a layout builder route.
   *
   * Other modules can change the result with
   * hook_varbase_layout_builder__is_layout_builder_route_alter().
   *
   * @return bool
   *   Returns true for layout builder routes.
   */
  public static function isLayoutBuilderRoute(): bool {
    $cache = \Drupal::cache('memory');
    if ($cached = $cache->get(__METHOD__)) {
      return $cached->data;
    }

    $route_name = \Drupal::routeMatch()->getRouteName();
    $layout_builder_route = FALSE;

    if ($route_name !== NULL && preg_match('/^(layout_builder\.([^.]+\.)?)/', $route_name)) {
      $layout_builder_route = TRUE;
    }

    $context = NULL;
    \Drupal::moduleHandler()->alter('varbase_layout_builder__is_layout_builder_route', $layout_builder_route, $context);
    $cache->set(__METHOD__, $layout_builder_route);
    return $layout_builder_route;
  }

  /**
   * Returns true if the current route is a dashboard route.
   *
   * Other modules can change the result with
   * hook_varbase_layout_builder__is_dashboard_route_alter().
   *
   * @return bool
   *   Returns true for dashboard routes.
   */
  public static function isDashboardRoute(): bool {
    $cache = \Drupal::cache('memory');
    if ($cached = $cache->get(__METHOD__)) {
      return $cached->data;
    }

    $route_name = \Drupal::routeMatch()->getRouteName();
    $dashboard_route = FALSE;

    if ($route_name !== NULL
      && (str_contains($route_name, 'dashboards') || str_contains(\Drupal::requestStack()->getCurrentRequest()->getPathInfo(), 'dashboards'))) {
      $dashboard_route = TRUE;
    }

    $context = NULL;
    \Drupal::moduleHandler()->alter('varbase_layout_builder__is_dashboard_route', $dashboard_route, $context);
    $cache->set(__METHOD__, $dashboard_route);
    return $dashboard_route;
  }

}
