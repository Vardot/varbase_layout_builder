<?php

namespace Drupal\lb_ux\Hook;

use Drupal\Core\DependencyInjection\ClassResolverInterface;
use Drupal\Core\Form\FormStateInterface;
use Drupal\Core\Hook\Attribute\Hook;
use Drupal\Core\Layout\LayoutPluginManagerInterface;
use Drupal\layout_builder\Plugin\Block\InlineBlock;
use Drupal\lb_ux\Element\LayoutBuilderUX;
use Drupal\lb_ux\Form\FormAlter;
use Drupal\lb_ux\Plugin\Block\InlineBlockUX;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

/**
 * Hook implementations for Layout Builder UX.
 */
class LbUxHooks {

  public function __construct(
    protected ClassResolverInterface $classResolver,
    #[Autowire(service: 'plugin.manager.core.layout')]
    protected LayoutPluginManagerInterface $layoutManager,
  ) {}

  /**
   * Implements hook_element_plugin_alter().
   */
  #[Hook('element_plugin_alter')]
  public function elementPluginAlter(array &$definitions): void {
    $definitions['layout_builder']['class'] = LayoutBuilderUX::class;
  }

  /**
   * Implements hook_block_alter().
   */
  #[Hook('block_alter')]
  public function blockAlter(array &$definitions): void {
    foreach ($definitions as &$definition) {
      if ($definition['class'] === InlineBlock::class) {
        $definition['class'] = InlineBlockUX::class;
      }
    }
  }

  /**
   * Implements hook_form_FORM_ID_alter() for the section and block forms.
   */
  #[Hook('form_layout_builder_configure_section_alter')]
  #[Hook('form_layout_builder_configure_block_alter')]
  public function formConfigureAlter(&$form, FormStateInterface $form_state, $form_id): void {
    $this->classResolver->getInstanceFromDefinition(FormAlter::class)->alterConfigureForm($form, $form_state);
  }

  /**
   * Implements hook_preprocess_HOOK() for the list of layouts.
   */
  #[Hook('preprocess_item_list__layouts')]
  public function preprocessItemListLayouts(&$variables): void {
    // Replace the icons with smaller versions.
    foreach (array_keys($variables['items']) as $layout_id) {
      if (isset($variables['items'][$layout_id]['value']['#title']['icon'])) {
        $definition = $this->layoutManager->getDefinition($layout_id);
        $variables['items'][$layout_id]['value']['#title']['icon'] = $definition->getIcon(60, 40, 1, 3);
      }
    }
  }

}
