<?php

declare(strict_types=1);

namespace Drupal\varbase_cta_block\Hook;

use Drupal\block_content\BlockContentInterface;
use Drupal\Core\Hook\Attribute\Hook;

/**
 * Hook implementations for the Varbase CTA Block module.
 */
class VarbaseCtaBlockHooks {

  /**
   * Implements hook_theme().
   */
  #[Hook('theme')]
  public function theme($existing, $type, $theme, $path): array {
    $templates = $path . '/templates';
    return [
      'block__inline_block__varbase_cta_block' => [
        'template' => 'block--inline-block--varbase-cta-block',
        'path' => $templates,
        'base hook' => 'block',
      ],
      'block__block_content__varbase_cta_block' => [
        'template' => 'block--block-content--varbase-cta-block',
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
    if (!$block_content instanceof BlockContentInterface || $block_content->bundle() != 'varbase_cta_block') {
      return;
    }

    $block_type_suggestion = 'block__block_content__varbase_cta_block';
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

}
