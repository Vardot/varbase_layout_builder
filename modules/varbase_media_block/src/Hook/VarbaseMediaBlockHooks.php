<?php

declare(strict_types=1);

namespace Drupal\varbase_media_block\Hook;

use Drupal\Core\Entity\EntityDisplayRepositoryInterface;
use Drupal\Core\Entity\EntityTypeManagerInterface;
use Drupal\Core\Form\FormStateInterface;
use Drupal\Core\Hook\Attribute\Hook;
use Drupal\block_content\BlockContentInterface;
use Drupal\media\Entity\Media;
use Drupal\media\MediaInterface;

/**
 * Hook implementations for the Varbase Media Block module.
 */
class VarbaseMediaBlockHooks {

  /**
   * Media view modes that are not offered on the media block form.
   */
  const IGNORED_VIEW_MODES = [
    'media.token',
    'media.slick',
    'media.media_library',
    'media.background_media',
    'media.browser_teaser',
    'media.field_preview',
    'media.varbase_media_hero_slider',
    'media.varbase_media_header',
    'media.varbase_heroslider',
    'media.large',
    'media.medium',
    'media.small',
    'media.autoloop',
    'media.autoplay',
    'media.looping',
    'media.cke_media_resize_small',
    'media.cke_media_resize_medium',
    'media.cke_media_resize_large',
    'media.cke_media_resize_xl',
    '_none',
  ];

  public function __construct(
    protected EntityDisplayRepositoryInterface $entityDisplayRepository,
    protected EntityTypeManagerInterface $entityTypeManager,
  ) {}

  /**
   * Implements hook_block_type_form_alter().
   */
  #[Hook('block_type_form_alter')]
  public function blockTypeFormAlter(array &$form, FormStateInterface &$form_state, string $block_type): void {
    if ($block_type != 'varbase_media_block') {
      return;
    }

    if (isset($form['field_media_view_mode']['widget'])) {
      $form['field_media_view_mode']['widget']['#options'] = $this->activeMediaViewModeOptions();

      // Set the media original view mode as the default on creating the block.
      if (isset($form['field_media_view_mode']['widget']['#default_value'])
        && !isset($form['field_media_view_mode']['widget']['#default_value'][0])) {
        $form['field_media_view_mode']['widget']['#default_value'][0] = isset($form['field_media_view_mode']['widget']['#options']['media.original']) ? 'media.original' : 'default';
      }
    }

    // Rebuild the form when the media changes.
    if (isset($form['field_media']['widget'][0])) {
      $form['field_media']['widget'][0]['#ajax'] = [
        'callback' => [static::class, 'mediaAjaxCallback'],
        'wrapper' => 'varbase-media-block-form-wrapper',
        'event' => 'change',
      ];
    }

    $form['#prefix'] = '<div id="varbase-media-block-form-wrapper">';
    $form['#suffix'] = '</div>';

    // Control the initial visibility of the link field.
    $form['#after_build'][] = [static::class, 'controlLinkVisibility'];
  }

  /**
   * AJAX callback: returns the rebuilt media block form.
   */
  public static function mediaAjaxCallback(array &$form, FormStateInterface $form_state): array {
    return $form;
  }

  /**
   * After build callback: shows the link field for image media only.
   */
  public static function controlLinkVisibility(array $form, FormStateInterface $form_state): array {
    $media_ids = [
      $form['field_media']['widget']['selection'][0]['target_id']['#value'] ?? NULL,
      $form['field_media']['widget']['media_library_selection']['#value'] ?? NULL,
      $form_state->getValues()['field_media'][0]['target_id'] ?? NULL,
    ];
    $media_bundle = NULL;
    foreach ($media_ids as $media_id) {
      if ($media_id && ($media = Media::load($media_id))) {
        $media_bundle = $media->bundle();
        break;
      }
    }

    if (isset($form['field_link'])) {
      $form['field_link']['#access'] = TRUE;

      // Media types that hide the link field. JavaScript handles changes.
      $hidden_media_types = ['video', 'remote_video', 'audio', 'file'];
      if ($media_bundle && in_array($media_bundle, $hidden_media_types)) {
        $form['field_link']['#attributes']['class'][] = 'js-media-link-hidden';
        $form['field_link']['#attributes']['style'] = 'display: none;';
        $form['field_link']['#attributes']['data-media-type'] = $media_bundle;
      }
      else {
        $form['field_link']['#attributes']['data-media-type'] = $media_bundle ?: 'unknown';
      }

      $form['media_bundle_type_tracker'] = [
        '#type' => 'hidden',
        '#value' => $media_bundle ?: '',
        '#attributes' => [
          'class' => ['media-bundle-type-tracker'],
          'data-current-bundle' => $media_bundle ?: '',
        ],
      ];
    }

    $form['#attached']['library'][] = 'varbase_media_block/media_block_link_field';

    return $form;
  }

  /**
   * Returns the enabled media view modes offered on the media block form.
   */
  protected function activeMediaViewModeOptions(): array {
    $options = [];
    foreach ($this->entityDisplayRepository->getViewModes('media') as $view_mode) {
      if ($view_mode['status'] == TRUE && !in_array($view_mode['id'], self::IGNORED_VIEW_MODES)) {
        $options[$view_mode['id']] = $view_mode['label'];
      }
    }
    return $options;
  }

  /**
   * Implements hook_theme().
   */
  #[Hook('theme')]
  public function theme($existing, $type, $theme, $path): array {
    $templates = $path . '/templates';
    return [
      'block__inline_block__varbase_media_block' => [
        'template' => 'block--inline-block--varbase-media-block',
        'path' => $templates,
        'base hook' => 'block',
      ],
      'block__block_content__varbase_media_block' => [
        'template' => 'block--block-content--varbase-media-block',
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
    if (!$block_content instanceof BlockContentInterface || $block_content->bundle() != 'varbase_media_block') {
      return;
    }

    $block_type_suggestion = 'block__block_content__varbase_media_block';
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
   * Implements hook_preprocess_HOOK() for block.
   */
  #[Hook('preprocess_block')]
  public function preprocessBlock(&$variables): void {
    if (isset($variables['content']['field_media'], $variables['content']['field_media_view_mode'])) {
      $content = &$variables['content'];
      $image_only_link = FALSE;
    }
    elseif (isset($variables['content']['content']['field_media'], $variables['content']['content']['field_media_view_mode'])) {
      $content = &$variables['content']['content'];
      $image_only_link = TRUE;
    }
    else {
      return;
    }

    $block_field_media = $content['#block_content']->get('field_media');
    $block_field_media_view_mode = $content['#block_content']->get('field_media_view_mode');

    if ($block_field_media->first() !== NULL) {
      $media = Media::load($block_field_media->first()->getValue()['target_id']);

      if ($media instanceof MediaInterface && $block_field_media_view_mode->first() !== NULL) {
        $media_view_mode = str_replace('media.', '', $block_field_media_view_mode->first()->getValue()['target_id']);

        // Render the media with the selected media view mode.
        $content['field_media'] = $this->entityTypeManager
          ->getViewBuilder($media->getEntityTypeId())
          ->view($media, $media_view_mode);

        if (isset($content['field_link']) && (!$image_only_link || $media->bundle() == 'image')) {
          $variables['media_link'] = $content['field_link'];
        }
      }
    }

    // The view mode and link fields are not rendered in the template.
    unset($content['field_media_view_mode'], $content['field_link']);
  }

}
