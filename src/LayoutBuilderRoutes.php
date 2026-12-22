<?php

declare(strict_types=1);

namespace Drupal\varbase_layout_builder;

use Drupal\Core\Extension\ModuleHandlerInterface;
use Drupal\Core\Routing\RouteMatchInterface;
use Symfony\Component\HttpFoundation\RequestStack;

/**
 * Tells Layout Builder and dashboard routes apart.
 */
class LayoutBuilderRoutes {

  /**
   * Results for the current request, keyed by check.
   *
   * @var bool[]
   */
  protected array $results = [];

  public function __construct(
    protected RouteMatchInterface $routeMatch,
    protected RequestStack $requestStack,
    protected ModuleHandlerInterface $moduleHandler,
  ) {}

  /**
   * Returns TRUE if the current route is a Layout Builder route.
   *
   * Other modules can change the result with
   * hook_varbase_layout_builder__is_layout_builder_route_alter().
   */
  public function isLayoutBuilderRoute(): bool {
    if (isset($this->results['layout_builder'])) {
      return $this->results['layout_builder'];
    }

    $route_name = $this->routeMatch->getRouteName();
    $result = $route_name !== NULL && (bool) preg_match('/^(layout_builder\.([^.]+\.)?)/', $route_name);

    $context = NULL;
    $this->moduleHandler->alter('varbase_layout_builder__is_layout_builder_route', $result, $context);
    return $this->results['layout_builder'] = $result;
  }

  /**
   * Returns TRUE if the current route is a dashboards route.
   */
  public function isDashboardsRoute(): bool {
    return $this->matchesDashboard('dashboards');
  }

  /**
   * Returns TRUE if the current route is a dashboard route.
   */
  public function isDashboardRoute(): bool {
    return $this->matchesDashboard('dashboard');
  }

  /**
   * Checks the route name and path for a dashboard keyword.
   *
   * Other modules can change the result with
   * hook_varbase_layout_builder__is_dashboard_route_alter().
   */
  protected function matchesDashboard(string $keyword): bool {
    if (isset($this->results[$keyword])) {
      return $this->results[$keyword];
    }

    $route_name = $this->routeMatch->getRouteName();
    $path = $this->requestStack->getCurrentRequest()?->getPathInfo() ?? '';
    $result = $route_name !== NULL && (str_contains($route_name, $keyword) || str_contains($path, $keyword));

    $context = NULL;
    $this->moduleHandler->alter('varbase_layout_builder__is_dashboard_route', $result, $context);
    return $this->results[$keyword] = $result;
  }

}
