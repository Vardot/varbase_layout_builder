<?php

namespace Drupal\varbase_layout_builder\Hook;

use Drupal\Core\Access\AccessManagerInterface;
use Drupal\Core\Asset\AttachedAssetsInterface;
use Drupal\Core\Cache\CacheableMetadata;
use Drupal\Core\Config\ConfigFactoryInterface;
use Drupal\Core\Entity\EntityInterface;
use Drupal\Core\Extension\ModuleExtensionList;
use Drupal\Core\Extension\ThemeHandlerInterface;
use Drupal\Core\Form\FormStateInterface;
use Drupal\Core\Hook\Attribute\Hook;
use Drupal\Core\Path\CurrentPathStack;
use Drupal\Core\Path\PathValidatorInterface;
use Drupal\Core\Session\AccountProxyInterface;
use Drupal\Core\StringTranslation\StringTranslationTrait;
use Drupal\Core\Template\Attribute;
use Drupal\Core\Theme\ThemeManagerInterface;
use Drupal\Core\Url;
use Drupal\varbase_layout_builder\Element\VarbaseLayoutBuilderUX;
use Drupal\varbase_layout_builder\LayoutBuilderRoutes;
use Symfony\Component\HttpFoundation\RequestStack;

/**
 * Hook implementations for Varbase Layout Builder.
 */
class VarbaseLayoutBuilderHooks {

  use StringTranslationTrait;

  public function __construct(
    protected AccountProxyInterface $currentUser,
    protected AccessManagerInterface $accessManager,
    protected ThemeManagerInterface $themeManager,
    protected ConfigFactoryInterface $configFactory,
    protected CurrentPathStack $currentPath,
    protected PathValidatorInterface $pathValidator,
    protected RequestStack $requestStack,
    protected ThemeHandlerInterface $themeHandler,
    protected ModuleExtensionList $moduleExtensionList,
  ) {}

  /**
   * Implements hook_entity_operation().
   */
  #[Hook('entity_operation')]
  public function entityOperation(EntityInterface $entity, ?CacheableMetadata $cacheable_metadata = NULL): array {
    if ($cacheable_metadata) {
      $cacheable_metadata->addCacheContexts(['user.permissions']);
    }
    $account = $this->currentUser;
    $entity_type_id = $entity->getEntityTypeId();

    $route_name = "layout_builder.overrides.$entity_type_id.view";
    $route_parameters = [
      $entity_type_id => $entity->id(),
    ];

    // If current user has access to route, then add the operation link. The
    // access check will only return TRUE if the bundle is Layout Builder-
    // enabled, overrides are allowed, and user has necessary permissions.
    $access_manager = $this->accessManager;
    if (!$access_manager->checkNamedRoute($route_name, $route_parameters, $account)) {
      return [];
    }

    $operations = [];
    $operations['layout'] = [
      'title' => $this->t('Layout'),
      'url' => Url::fromRoute($route_name, $route_parameters),
      'weight' => 50,
    ];
    return $operations;
  }

  /**
   * Implements hook_form_alter().
   */
  #[Hook('form_alter')]
  public function formAlter(&$form, FormStateInterface $form_state, $form_id): void {
    if ($this->themeManager->getActiveTheme()->getName() !== $this->configFactory->get('system.theme')->get('admin')) {
      // Only for layout builder forms.
      if (isset($form_id) && strpos($form_id, '_layout_builder_form') !== FALSE) {
        // Attache the Varbase Layout Builder enhancements library.
        $form['#attached']['library'][] = 'varbase_layout_builder/enhancements';

        // Attache the Varbase Layout Builder configure section admin library.
        $form['#attached']['library'][] = 'varbase_layout_builder/configure-section.admin';

        // No revision information or revision log message.
        if (isset($form['revision_information'])) {
          $form['revision_information']['#disabled'] = TRUE;
          $form['revision_information']['#attributes']['style'][] = 'display: none;';
          $form['revision_information']['#prefix'] = '<div style="display: none;">';
          $form['revision_information']['#suffix'] = '</div>';
        }

        // Hide revision.
        if (isset($form['revision'])) {
          $form['revision']['#default_value'] = TRUE;
          $form['revision']['#disabled'] = TRUE;
          $form['revision']['#attributes']['style'][] = 'display:none;';
        }

        // Hide revision log message.
        if (isset($form['revision_log_message'])) {
          $form['revision_log_message']['#disabled'] = TRUE;
          $form['revision_log_message']['#attributes']['style'][] = 'display:none;';
        }

        // Hide rabbit hole fields.
        if (isset($form['rabbit_hole'])) {
          $form['rabbit_hole']['#access'] = FALSE;
        }

        if (isset($form['actions']['rebuild-layout'])) {
          $form['actions']['rebuild-layout']['#attributes']['class'][] = 'btn btn-primary';
        }

        // Style the Reorder sections action button.
        if (isset($form['actions']['move_sections'])) {
          $form['actions']['move_sections']['#attributes']['class'][] = 'btn btn-primary';
        }
      }
    }

    $config = $this->configFactory->get('varbase_layout_builder.settings');
    $use_claro = $config->get('use_claro');
    if (isset($use_claro) && $use_claro == 1) {
      $applicable_forms = [
        'layout_builder_add_block',
        'layout_builder_update_block',
        'media_image_edit_form',
      ];

      $add_admin_theme = FALSE;
      if (in_array($form_id, $applicable_forms)) {
        $add_admin_theme = TRUE;
      }
      else {
        $current_path = $this->currentPath->getPath();
        $url_object = $this->pathValidator->getUrlIfValid($current_path);
        if (isset($url_object)
          && is_object($url_object)
          && $url_object->isRouted()
          && preg_match('/^layout_builder\.overrides\.[a-z0-9_]+\.view$/', $url_object->getRouteName())) {
          $add_admin_theme = TRUE;
        }
      }

      $request_stack_current_request = $this->requestStack->getCurrentRequest();
      $current_request = [];
      if ($request_stack_current_request->getMethod() === 'GET') {
        $current_request = $request_stack_current_request->query->all();
      }
      else {
        $current_request = $request_stack_current_request->request->all();
      }

      $dialog_has_target_layout_builder_modal = FALSE;
      if (isset($current_request['dialogOptions'])
        && isset($current_request['dialogOptions']['target'])
        && $current_request['dialogOptions']['target'] == 'layout-builder-modal') {
        $dialog_has_target_layout_builder_modal = TRUE;
      }

      if ($add_admin_theme
        && ($this->themeHandler->themeExists('claro') || $this->themeHandler->themeExists('gin'))
        && ($this->themeManager->getActiveTheme()->getName() !== $this->configFactory->get('system.theme')->get('admin')
        || $dialog_has_target_layout_builder_modal)) {
        // Add the Claro styling library.
        $form['#attached']['library'][] = 'varbase_layout_builder/claro10';
      }
    }
  }

  /**
   * Implements hook_form_BASE_FORM_ID_alter() for node_form.
   */
  #[Hook('form_node_form_alter')]
  public function formNodeFormAlter(&$form, FormStateInterface $form_state): void {
    if (isset($form['actions'])) {
      $actions_array_keys = array_keys($form['actions']);
      foreach ($actions_array_keys as $action) {
        if ($action != 'preview'
            && isset($form['actions'][$action]['#type'])
            && $form['actions'][$action]['#type'] === 'submit') {
          $form['actions'][$action]['#submit'][] = [static::class, 'formNodeFormSubmit'];
        }
      }
    }
  }

  /**
   * Process the Varbase Layout Builder form node form submit.
   *
   * @param array $form
   *   The form object.
   * @param \Drupal\Core\Form\FormStateInterface $form_state
   *   The form status.
   */
  public static function formNodeFormSubmit(array &$form, FormStateInterface $form_state): void {
    $node = $form_state->getFormObject()->getEntity();
    $node_type_display = \Drupal::service('entity_display.repository')->getViewDisplay('node', $node->bundle(), 'default');

    // Only When submitted after a new creation of a node with which it's
    // content type has an enabled layout builder on it's default display.
    if (!($form_state->getFormObject()->getOperation() === 'edit')
        && !empty($node_type_display)
        && $node_type_display->isLayoutBuilderEnabled()) {
      // Check if layout selection is not none.
      $layout_selection_is_none = TRUE;
      $layout_selection_value = $form_state->getValue('layout_selection');
      if (is_array($layout_selection_value)
          && isset($layout_selection_value[0])
          && $layout_selection_value[0]['target_id']
          && !empty($layout_selection_value[0]['target_id'])) {
        $layout_selection_is_none = FALSE;
      }

      // Get a valid edit layout url.
      $edit_layout_url = \Drupal::pathValidator()->getUrlIfValid('node/' . $node->id() . '/layout');

      // Have the permission name to change the layout for this content type.
      $bundle_permission_name = 'configure all ' . $node->bundle() . ' node layout overrides';
      $user = \Drupal::currentUser();
      $user_has_permission_to_manage_the_layout = ($user->hasPermission('configure any layout') || $user->hasPermission($bundle_permission_name));

      if (!empty($edit_layout_url)
          && $layout_selection_is_none
          && $user_has_permission_to_manage_the_layout) {
        // Remove destination if we do have it before we create the node.
        $request = \Drupal::request();
        if ($request->query->has('destination')) {
          $request->query->remove('destination');
        }

        $form_state->setRedirectUrl($edit_layout_url);
      }
    }
  }

  /**
   * Implements hook_element_plugin_alter().
   */
  #[Hook('element_plugin_alter')]
  public function elementPluginAlter(array &$definitions): void {
    $definitions['layout_builder']['class'] = VarbaseLayoutBuilderUX::class;
  }

  /**
   * Implements hook_layout_alter().
   */
  #[Hook('layout_alter')]
  public function layoutAlter(&$definitions): void {
    if ($this->themeManager->getActiveTheme()->getName() !== $this->configFactory->get('system.theme')->get('admin')) {
      foreach ($definitions as $key => $definition) {
        if ($definition->getClass() === 'Drupal\bootstrap_layout_builder\Plugin\Layout\BootstrapLayout') {
          $definitions[$key]->setClass('\Drupal\varbase_layout_builder\Plugin\Layout\VarbaseLayoutBuilderBootstrapLayout');
        }
      }
    }
    else {
      foreach ($definitions as $key => $definition) {
        if ($definition->getClass() === 'Drupal\bootstrap_layout_builder\Plugin\Layout\BootstrapLayout') {
          $definitions[$key]->setClass('\Drupal\Core\Layout\LayoutDefault');
        }
      }
    }
  }

  /**
   * Implements hook_preprocess_HOOK() for blb_container_wrapper.
   */
  #[Hook('preprocess_blb_container_wrapper')]
  public function preprocessBlbContainerWrapper(&$variables): void {
    if ($this->themeManager->getActiveTheme()->getName() !== $this->configFactory->get('system.theme')->get('admin')) {
      $variables['attributes']['class'][] = 'vlb-section';
    }
  }

  /**
   * Implements hook_theme().
   */
  #[Hook('theme')]
  public function theme(): array {
    return [
      'blb_container_wrapper' => [
        'template' => 'vlb-container-wrapper',
        'variables' => [
          'attributes' => [],
          'children' => [],
        ],
      ],
      'blb_container' => [
        'template' => 'vlb-container',
        'variables' => [
          'attributes' => [],
          'children' => [],
        ],
      ],
      'blb_section' => [
        'template' => 'vlb-section',
        'render element' => 'content',
        'base hook' => 'layout',
      ],
    ];
  }

  /**
   * Implements hook_preprocess_HOOK() for blb_section.
   */
  #[Hook('preprocess_blb_section')]
  public function preprocessBlbSection(&$variables): void {
    if ($this->themeManager->getActiveTheme()->getName() !== $this->configFactory->get('system.theme')->get('admin')) {
      if (isset($variables['content']['section_header']['#attributes'])) {
        $variables['region_attributes']['section_header'] = new Attribute($variables['content']['section_header']['#attributes']);
      }

      if (isset($variables['content']['#settings']['container_width'])
      && $variables['content']['#settings']['container_width'] !== '') {
        // VLB layout defaults.
        $vlb_layout_defaults = $this->configFactory->get('varbase_layout_builder.layout_defaults');

        // Container width layout configs.
        $container_width_layout_options = $vlb_layout_defaults->get('container_width');
        $container_widths = [];
        if (isset($container_width_layout_options['build_options'])) {
          $container_widths = $container_width_layout_options['build_options'];
        }

        if (isset($container_widths[$variables['content']['#settings']['container_width']])) {
          $variables['content']['#settings']['container_width_classes'] = $container_widths[$variables['content']['#settings']['container_width']];
        }
      }
    }
  }

  /**
   * Implements hook_library_info_alter().
   */
  #[Hook('library_info_alter')]
  public function libraryInfoAlter(&$libraries, $extension): void {
    if ($this->themeManager->getActiveTheme()->getName() !== $this->configFactory->get('system.theme')->get('admin')) {
      if ($extension == 'bootstrap_styles'
        && isset($libraries['plugin.scroll_effects.build'])) {
        $libraries['plugin.scroll_effects.build'] = ['dependencies' => ['varbase_layout_builder/aso.local']];
      }
      elseif ($extension == 'bootstrap_layout_builder'
        && isset($libraries['layout_builder_form_style'])) {
        $new_path = '/' . $this->moduleExtensionList->getPath('varbase_layout_builder') . '/js';
        $new_js = [];
        $replacements = [
          'js/layout-tab-scripts.js' => $new_path . '/vlb-layout-tab-scripts.js',
        ];

        foreach ($libraries['layout_builder_form_style']['js'] as $source => $options) {
          if (isset($replacements[$source])) {
            $new_js[$replacements[$source]] = $options;
          }
          else {
            $new_js[$source] = $options;
          }
        }

        $libraries['layout_builder_form_style']['js'] = $new_js;
      }
      elseif ($extension == 'lb_ux'
        && isset($libraries['drupal.lb_ux'])) {
        $origin_url = $this->requestStack->getCurrentRequest()->getSchemeAndHttpHost() . $this->requestStack->getCurrentRequest()->getBaseUrl();
        $new_path = $origin_url . '/' . $this->moduleExtensionList->getPath('varbase_layout_builder');

        $new_css = [];
        $replacements = [
          'css/layout-builder-ux.css' => $new_path . '/css/theme/layout-builder-ux.css',
        ];

        foreach ($libraries['drupal.lb_ux']['css']['theme'] as $source => $options) {
          if (isset($replacements[$source])) {
            $new_css[$replacements[$source]] = $options;
          }
          else {
            $new_css[$source] = $options;
          }
        }

        $libraries['drupal.lb_ux']['css']['theme'] = $new_css;
      }
    }
  }

  /**
   * Implements hook_element_info_alter().
   */
  #[Hook('element_info_alter')]
  public function elementInfoAlter(array &$info): void {
    // Add Admin theme condition class switcher.
    if ($this->themeManager->getActiveTheme()->getName() == $this->configFactory->get('system.theme')->get('admin')) {
      if (isset($info['layout_builder']) && isset($info['layout_builder']['#pre_render'])) {
        foreach ($info['layout_builder']['#pre_render'] as $key => $class_name) {
          if ($class_name === '\Drupal\section_library\SectionLibraryRender::preRender') {
            unset($info[$key]);
            $info['layout_builder']['#pre_render'][$key] = '\Drupal\varbase_layout_builder\Theme\VarbaseSectionLibraryRender::preRender';
          }
        }
      }
    }
  }

  /**
   * Implements hook_css_alter().
   */
  #[Hook('css_alter')]
  public function cssAlter(&$css, AttachedAssetsInterface $assets): void {
    if ($this->themeManager->getActiveTheme()->getName() == $this->configFactory->get('system.theme')->get('admin')
      && LayoutBuilderRoutes::isLayoutBuilderRoute()
      && LayoutBuilderRoutes::isDashboardRoute()) {
      unset($css['core/misc/dialog/off-canvas/css/reset.css']);
      unset($css['core/misc/dialog/off-canvas/css/wrapper.css']);
      unset($css['core/misc/dialog/off-canvas/css/titlebar.css']);
      unset($css['core/misc/dialog/off-canvas/css/dropbutton.css']);
      unset($css['core/misc/dialog/off-canvas/css/messages.css']);
      unset($css['core/misc/dialog/off-canvas/css/details.css']);
      unset($css['core/misc/dialog/off-canvas/css/form.css']);
      unset($css['core/misc/dialog/off-canvas/css/button.css']);
      unset($css['core/misc/dialog/off-canvas/css/base.css']);
      unset($css['core/misc/dialog/off-canvas/css/table.css']);
      unset($css['core/misc/dialog/off-canvas/css/utility.css']);
      unset($css['core/misc/dialog/off-canvas/css/drupal.css']);
    }
  }

}
