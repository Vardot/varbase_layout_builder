<?php

declare(strict_types=1);

namespace Drupal\varbase_heading_block\Hook;

use Drupal\block_content\BlockContentInterface;
use Drupal\Core\Form\FormStateInterface;
use Drupal\Core\Hook\Attribute\Hook;

/**
 * Hook implementations for the Varbase Heading Block module.
 */
class VarbaseHeadingBlockHooks {

  /**
   * Implements hook_theme().
   */
  #[Hook('theme')]
  public function theme($existing, $type, $theme, $path): array {
    $templates = $path . '/templates';
    return [
      'block__inline_block__varbase_heading_block' => [
        'template' => 'block--inline-block--varbase-heading-block',
        'path' => $templates,
        'base hook' => 'block',
      ],
      'block__block_content__varbase_heading_block' => [
        'template' => 'block--block-content--varbase-heading-block',
        'path' => $templates,
        'base hook' => 'block',
      ],
    ];
  }

  /**
   * Implements hook_theme_suggestions_HOOK_alter() for block.
   */
  #[Hook('theme_suggestions_block_alter')]
  public function themeSuggestionsBlockAlter(array &$suggestions, array $variables): void {
    $block_content = $variables['elements']['content']['#block_content'] ?? NULL;
    if (!$block_content instanceof BlockContentInterface || $block_content->bundle() != 'varbase_heading_block') {
      return;
    }

    $block_type_suggestion = 'block__block_content__varbase_heading_block';
    $suggestions_rev = array_reverse($suggestions);
    $index = array_search('block__block_content', $suggestions_rev);
    if (is_numeric($index)) {
      array_splice($suggestions_rev, $index, 0, $block_type_suggestion);
      $suggestions = array_reverse($suggestions_rev);
    }
    else {
      $suggestions[] = $block_type_suggestion;
    }
  }

  /**
   * Implements hook_form_FORM_ID_alter() for Layout Builder block forms.
   */
  #[Hook('form_layout_builder_add_block_alter')]
  #[Hook('form_layout_builder_update_block_alter')]
  public function formLayoutBuilderBlockAlter(&$form, FormStateInterface $form_state, $form_id): void {
    $block = $form_state->getBuildInfo()['callback_object']->getCurrentComponent();
    $block_type_id = explode(':', $block->get('configuration')['id']);

    if (in_array('varbase_heading_block', $block_type_id)) {
      $form['settings']['label_display']['#default_value'] = TRUE;
      $form['settings']['label_display']['#access'] = FALSE;
    }
  }

  /**
   * Implements hook_preprocess_HOOK() for block.
   */
  #[Hook('preprocess_block')]
  public function preprocessBlock(&$variables): void {
    if (isset($variables['content']['field_varbase_heading_size'])) {
      $variables['heading_size'] = $variables['content']['field_varbase_heading_size'];
      unset($variables['content']['field_varbase_heading_size']);
    }
    elseif (isset($variables['content']['content']['field_varbase_heading_size'])) {
      $variables['heading_size'] = $variables['content']['content']['field_varbase_heading_size'];
      unset($variables['content']['content']['field_varbase_heading_size']);
    }
  }

}
