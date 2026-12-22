<?php

declare(strict_types=1);

namespace Drupal\varbase_layout_builder\Hook;

use Drupal\Core\Access\AccessManagerInterface;
use Drupal\Core\Asset\AttachedAssetsInterface;
use Drupal\Core\Cache\CacheableMetadata;
use Drupal\Core\Config\ConfigFactoryInterface;
use Drupal\Core\DependencyInjection\DependencySerializationTrait;
use Drupal\Core\Entity\EntityDisplayRepositoryInterface;
use Drupal\Core\Entity\EntityInterface;
use Drupal\Core\Extension\ModuleExtensionList;
use Drupal\Core\Extension\ThemeExtensionList;
use Drupal\Core\Extension\ThemeHandlerInterface;
use Drupal\Core\Form\FormStateInterface;
use Drupal\Core\Hook\Attribute\Hook;
use Drupal\Core\Path\CurrentPathStack;
use Drupal\Core\Path\PathValidatorInterface;
use Drupal\Core\Session\AccountInterface;
use Drupal\Core\StringTranslation\StringTranslationTrait;
use Drupal\Core\Template\Attribute;
use Drupal\Core\Theme\ThemeManagerInterface;
use Drupal\Core\Url;
use Drupal\layout_builder\Plugin\Block\InlineBlock;
use Drupal\varbase_layout_builder\Element\VarbaseLayoutBuilderUX;
use Drupal\varbase_layout_builder\LayoutBuilderRoutes;
use Drupal\varbase_layout_builder\Plugin\Block\VarbaseLayoutBuilderInlineBlock;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\HttpFoundation\RequestStack;

/**
 * Hook implementations for the Varbase Layout Builder module.
 */
class VarbaseLayoutBuilderHooks {

  use DependencySerializationTrait;
  use StringTranslationTrait;

  public function __construct(
    protected AccountInterface $currentUser,
    protected AccessManagerInterface $accessManager,
    protected ConfigFactoryInterface $configFactory,
    protected ThemeManagerInterface $themeManager,
    protected ThemeHandlerInterface $themeHandler,
    protected CurrentPathStack $currentPath,
    protected PathValidatorInterface $pathValidator,
    #[Autowire(service: 'extension.list.module')]
    protected ModuleExtensionList $moduleList,
    #[Autowire(service: 'extension.list.theme')]
    protected ThemeExtensionList $themeList,
    protected LayoutBuilderRoutes $layoutBuilderRoutes,
    protected EntityDisplayRepositoryInterface $entityDisplayRepository,
    protected RequestStack $requestStack,
  ) {}

  /**
   * Returns TRUE when the active theme is not the admin theme.
   */
  protected function isFrontendTheme(): bool {
    return $this->themeManager->getActiveTheme()->getName() !== $this->configFactory->get('system.theme')->get('admin');
  }

  /**
   * Implements hook_entity_operation().
   */
  #[Hook('entity_operation')]
  public function entityOperation(EntityInterface $entity, ?CacheableMetadata $cacheable_metadata = NULL): array {
    $cacheable_metadata?->addCacheContexts(['user.permissions']);

    $entity_type_id = $entity->getEntityTypeId();
    if (!$this->currentUser->hasPermission('configure any layout')
      && !$this->currentUser->hasPermission('configure all ' . $entity->bundle() . ' ' . $entity_type_id . ' layout overrides')
      && !$this->currentUser->hasPermission('access layout builder page')) {
      return [];
    }

    // The access check only passes if the bundle is Layout Builder-enabled,
    // overrides are allowed, and the user has the needed permissions.
    $route_name = 'layout_builder.overrides.' . $entity_type_id . '.view';
    $route_parameters = [$entity_type_id => $entity->id()];
    if (!$this->accessManager->checkNamedRoute($route_name, $route_parameters, $this->currentUser)) {
      return [];
    }

    return [
      'layout' => [
        'title' => $this->t('Layout'),
        'url' => Url::fromRoute($route_name, $route_parameters),
        'weight' => 50,
      ],
    ];
  }

  /**
   * Implements hook_form_alter().
   */
  #[Hook('form_alter')]
  public function formAlter(&$form, FormStateInterface $form_state, $form_id): void {
    // Only for layout builder forms on the front-end theme.
    if ($this->isFrontendTheme() && isset($form_id) && str_contains($form_id, '_layout_builder_form')) {
      $form['#attached']['library'][] = 'varbase_layout_builder/enhancements';
      $form['#attached']['library'][] = 'varbase_layout_builder/configure-section.admin';

      // No revision information or revision log message.
      if (isset($form['revision_information'])) {
        $form['revision_information']['#disabled'] = TRUE;
        $form['revision_information']['#attributes']['style'][] = 'display: none;';
        $form['revision_information']['#prefix'] = '<div style="display: none;">';
        $form['revision_information']['#suffix'] = '</div>';
      }

      if (isset($form['revision'])) {
        $form['revision']['#default_value'] = TRUE;
        $form['revision']['#disabled'] = TRUE;
        $form['revision']['#attributes']['style'][] = 'display:none;';
      }

      if (isset($form['revision_log_message'])) {
        $form['revision_log_message']['#disabled'] = TRUE;
        $form['revision_log_message']['#attributes']['style'][] = 'display:none;';
      }

      if (isset($form['rabbit_hole'])) {
        $form['rabbit_hole']['#access'] = FALSE;
      }

      if (isset($form['actions']['rebuild-layout'])) {
        $form['actions']['rebuild-layout']['#attributes']['class'][] = 'btn btn-primary';
      }

      if (isset($form['actions']['move_sections'])) {
        $form['actions']['move_sections']['#attributes']['class'][] = 'btn btn-primary';
      }
    }

    if ($this->configFactory->get('varbase_layout_builder.settings')->get('use_claro') != 1) {
      return;
    }

    $applicable_forms = [
      'layout_builder_add_block',
      'layout_builder_update_block',
      'media_image_edit_form',
    ];
    $add_admin_theme = in_array($form_id, $applicable_forms);
    if (!$add_admin_theme) {
      $url_object = $this->pathValidator->getUrlIfValid($this->currentPath->getPath());
      $add_admin_theme = $url_object
        && $url_object->isRouted()
        && preg_match('/^layout_builder\.overrides\.[a-z0-9_]+\.view$/', $url_object->getRouteName());
    }

    if ($add_admin_theme && $this->isFrontendTheme()) {
      if ($this->themeHandler->themeExists('gin')) {
        $form['#attached']['library'][] = 'varbase_layout_builder/gin';
      }
      elseif ($this->themeHandler->themeExists('claro')) {
        $form['#attached']['library'][] = 'varbase_layout_builder/claro';
      }
    }
  }

  /**
   * Implements hook_form_BASE_FORM_ID_alter() for node_form.
   */
  #[Hook('form_node_form_alter')]
  public function formNodeFormAlter(&$form, FormStateInterface $form_state): void {
    foreach (array_keys($form['actions'] ?? []) as $action) {
      if ($action != 'preview'
        && isset($form['actions'][$action]['#type'])
        && $form['actions'][$action]['#type'] === 'submit') {
        $form['actions'][$action]['#submit'][] = [$this, 'nodeFormSubmit'];
      }
    }
  }

  /**
   * Submit callback: opens the layout page after a new node is created.
   *
   * Only when the content type has Layout Builder on its default display, no
   * layout was selected, and the user may manage the layout.
   */
  public function nodeFormSubmit(array &$form, FormStateInterface $form_state): void {
    $node = $form_state->getFormObject()->getEntity();
    $node_type_display = $this->entityDisplayRepository->getViewDisplay('node', $node->bundle(), 'default');

    if ($form_state->getFormObject()->getOperation() === 'edit'
      || empty($node_type_display)
      || !$node_type_display->isLayoutBuilderEnabled()) {
      return;
    }

    $layout_selection_value = $form_state->getValue('layout_selection');
    $layout_selection_is_none = empty($layout_selection_value[0]['target_id']);

    $edit_layout_url = $this->pathValidator->getUrlIfValid('node/' . $node->id() . '/layout');

    $user = $this->currentUser;
    $can_manage_layout = $user->hasPermission('configure any layout')
      || $user->hasPermission('configure all ' . $node->bundle() . ' node layout overrides');

    if (!empty($edit_layout_url) && $layout_selection_is_none && $can_manage_layout) {
      // Drop the destination so the redirect wins.
      $request = $this->requestStack->getCurrentRequest();
      if ($request?->query->has('destination')) {
        $request->query->remove('destination');
      }

      $form_state->setRedirectUrl($edit_layout_url);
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
   * Implements hook_block_alter().
   */
  #[Hook('block_alter')]
  public function blockAlter(array &$definitions): void {
    foreach ($definitions as &$definition) {
      if ($definition['class'] === InlineBlock::class) {
        $definition['class'] = VarbaseLayoutBuilderInlineBlock::class;
      }
    }
  }

  /**
   * Implements hook_layout_alter().
   */
  #[Hook('layout_alter')]
  public function layoutAlter(&$definitions): void {
    $class = $this->isFrontendTheme()
      ? '\Drupal\varbase_layout_builder\Plugin\Layout\VarbaseLayoutBuilderBootstrapLayout'
      : '\Drupal\Core\Layout\LayoutDefault';
    foreach ($definitions as $key => $definition) {
      if ($definition->getClass() === 'Drupal\bootstrap_layout_builder\Plugin\Layout\BootstrapLayout') {
        $definitions[$key]->setClass($class);
      }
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
      'ds_field_pattern_fallback' => [
        'template' => 'ds-field-pattern-fallback',
        'variables' => [
          'field' => [],
          'settings' => [],
          'label' => NULL,
          'label_hidden' => FALSE,
          'field_item_wrapper_element' => 'div',
          'field_items_classes' => '',
          'field_items_wrapper' => FALSE,
          'label_wrapper' => FALSE,
          'label_wrapper_element' => 'h3',
          'label_attributes' => [],
          'items' => [],
        ],
      ],
    ];
  }

  /**
   * Implements hook_preprocess_HOOK() for blb_container_wrapper.
   */
  #[Hook('preprocess_blb_container_wrapper')]
  public function preprocessBlbContainerWrapper(&$variables): void {
    if ($this->isFrontendTheme()) {
      $variables['attributes']['class'][] = 'vlb-section';
    }
  }

  /**
   * Implements hook_preprocess_HOOK() for blb_section.
   */
  #[Hook('preprocess_blb_section')]
  public function preprocessBlbSection(&$variables): void {
    if (!$this->isFrontendTheme()) {
      return;
    }

    if (isset($variables['content']['section_header']['#attributes'])) {
      $variables['region_attributes']['section_header'] = new Attribute($variables['content']['section_header']['#attributes']);
    }

    $container_width = $variables['content']['#settings']['container_width'] ?? '';
    if ($container_width !== '') {
      $container_width_layout_options = $this->configFactory->get('varbase_layout_builder.layout_defaults')->get('container_width');
      $container_widths = $container_width_layout_options['build_options'] ?? [];
      if (isset($container_widths[$container_width])) {
        $variables['content']['#settings']['container_width_classes'] = $container_widths[$container_width];
      }
    }
  }

  /**
   * Implements hook_library_info_alter().
   */
  #[Hook('library_info_alter')]
  public function libraryInfoAlter(&$libraries, $extension): void {
    if (!$this->isFrontendTheme()) {
      return;
    }

    if ($extension == 'bootstrap_styles' && isset($libraries['plugin.scroll_effects.build'])) {
      $libraries['plugin.scroll_effects.build'] = ['dependencies' => ['varbase_layout_builder/aso.local']];
    }
    elseif ($extension == 'bootstrap_layout_builder' && isset($libraries['layout_builder_form_style'])) {
      $new_path = '/' . $this->moduleList->getPath('varbase_layout_builder') . '/js';
      $replacements = [
        'js/layout-tab-scripts.js' => $new_path . '/vlb-layout-tab-scripts.js',
      ];

      $new_js = [];
      foreach ($libraries['layout_builder_form_style']['js'] as $source => $options) {
        $new_js[$replacements[$source] ?? $source] = $options;
      }
      $libraries['layout_builder_form_style']['js'] = $new_js;
    }
  }

  /**
   * Implements hook_element_info_alter().
   */
  #[Hook('element_info_alter')]
  public function elementInfoAlter(array &$info): void {
    // Swap the Section Library pre-render on the admin theme.
    if ($this->isFrontendTheme() || !isset($info['layout_builder']['#pre_render'])) {
      return;
    }

    foreach ($info['layout_builder']['#pre_render'] as $key => $class_name) {
      if ($class_name === '\Drupal\section_library\SectionLibraryRender::preRender') {
        unset($info[$key]);
        $info['layout_builder']['#pre_render'][$key] = '\Drupal\varbase_layout_builder\Theme\VarbaseSectionLibraryRender::preRender';
      }
    }
  }

  /**
   * Implements hook_css_alter().
   */
  #[Hook('css_alter')]
  public function cssAlter(&$css, AttachedAssetsInterface $assets): void {
    if (!$this->layoutBuilderRoutes->isLayoutBuilderRoute()) {
      return;
    }

    if ($this->themeHandler->themeExists('stable9')) {
      $stable_theme_css = $this->themeList->getPath('stable9') . '/css';
      foreach ([
        'layout_builder/layout-builder.css',
        'core/dialog/off-canvas.theme.css',
        'core/dialog/off-canvas.details.css',
        'core/dialog/off-canvas.reset.css',
        'core/dialog/off-canvas.base.css',
        'core/dialog/off-canvas.table.css',
        'core/dialog/off-canvas.tabledrag.css',
        'core/dialog/off-canvas.form.css',
        'core/dialog/off-canvas.button.css',
      ] as $file) {
        unset($css[$stable_theme_css . '/' . $file]);
      }
    }

    foreach ([
      'reset',
      'wrapper',
      'titlebar',
      'dropbutton',
      'messages',
      'details',
      'form',
      'button',
      'base',
      'table',
      'utility',
      'drupal',
    ] as $name) {
      unset($css['core/misc/dialog/off-canvas/css/' . $name . '.css']);
    }

    if ($this->isFrontendTheme()) {
      unset($css['core/modules/layout_builder/css/off-canvas.css']);
    }
  }

}
