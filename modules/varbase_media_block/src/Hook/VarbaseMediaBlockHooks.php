<?php

namespace Drupal\varbase_media_block\Hook;

use Drupal\Core\Entity\EntityTypeManagerInterface;
use Drupal\Core\Form\FormStateInterface;
use Drupal\Core\Hook\Attribute\Hook;
use Drupal\block_content\BlockContentInterface;
use Drupal\media\Entity\Media;
use Drupal\media\MediaInterface;

/**
 * Hook implementations for Varbase Media Block.
 */
class VarbaseMediaBlockHooks {

  public function __construct(
    protected EntityTypeManagerInterface $entityTypeManager,
  ) {}

  /**
   * Implements hook_block_type_form_alter().
   */
  #[Hook('block_type_form_alter')]
  public function blockTypeFormAlter(array &$form, FormStateInterface &$form_state, string $block_type): void {
    if ($block_type == 'varbase_media_block') {
      if (isset($form['field_media_view_mode'])
          && isset($form['field_media_view_mode']['widget'])) {

        $form['field_media_view_mode']['widget']['#options'] = static::activeMediaViewModeOptions();
      }

      if (isset($form['field_media']) && isset($form['field_link'])) {
        // Add AJAX callback to media field to rebuild form when media changes.
        if (isset($form['field_media']['widget'][0])) {
          $form['field_media']['widget'][0]['#ajax'] = [
            'callback' => [static::class, 'mediaAjaxCallback'],
            'wrapper' => 'varbase-media-block-form-wrapper',
            'event' => 'change',
          ];
        }

        // Add wrapper for AJAX.
        $form['#prefix'] = '<div id="varbase-media-block-form-wrapper">';
        $form['#suffix'] = '</div>';

        // Add after_build to control initial visibility.
        $form['#after_build'][] = [static::class, 'controlLinkVisibility'];
      }
    }
  }

  /**
   * AJAX callback: returns the rebuilt Varbase Media Block form.
   */
  public static function mediaAjaxCallback(array &$form, FormStateInterface $form_state): array {
    return $form;
  }

  /**
   * After build callback to control link field visibility based on media type.
   *
   * @param array $form
   *   Form definition for the Varbase Media Block form.
   * @param \Drupal\Core\Form\FormStateInterface $form_state
   *   Form state of the Varbase Media Block form.
   *
   * @return array
   *   The updated form.
   */
  public static function controlLinkVisibility(array $form, FormStateInterface $form_state): array {

    $media_bundle = NULL;

    // Check for media selection in different possible locations.
    // Location 1: In the widget selection array.
    if (isset($form['field_media']['widget']['selection'][0]['target_id']['#value'])) {
      $media_id = $form['field_media']['widget']['selection'][0]['target_id']['#value'];
      if ($media_id) {
        $media = Media::load($media_id);
        if ($media) {
          $media_bundle = $media->bundle();
        }
      }
    }

    // Location 2: In media_library_selection hidden field.
    if (empty($media_bundle) && isset($form['field_media']['widget']['media_library_selection']['#value'])) {
      $media_id = $form['field_media']['widget']['media_library_selection']['#value'];
      if ($media_id) {
        $media = Media::load($media_id);
        if ($media) {
          $media_bundle = $media->bundle();
        }
      }
    }

    // Location 3: Check form state values.
    if (empty($media_bundle)) {
      $values = $form_state->getValues();
      if (isset($values['field_media'][0]['target_id'])) {
        $media_id = $values['field_media'][0]['target_id'];
        if ($media_id) {
          $media = Media::load($media_id);
          if ($media) {
            $media_bundle = $media->bundle();
          }
        }
      }
    }

    // Control link field visibility based on media bundle.
    // Strategy: Always show by default, JavaScript will hide for non-image media.
    if (isset($form['field_link'])) {
      // Always keep link field accessible.
      $form['field_link']['#access'] = TRUE;

      // Define media types that should NOT show link field.
      $hidden_media_types = ['video', 'remote_video', 'audio', 'file'];

      // If we KNOW it's a media type that should be hidden, hide it.
      if ($media_bundle && in_array($media_bundle, $hidden_media_types)) {
        $form['field_link']['#attributes']['class'][] = 'js-media-link-hidden';
        $form['field_link']['#attributes']['style'] = 'display: none;';
        $form['field_link']['#attributes']['data-media-type'] = $media_bundle;
      }
      else {
        // For image or unknown (no media selected yet), keep visible.
        // This ensures link field shows up when user selects image first time.
        $form['field_link']['#attributes']['data-media-type'] = $media_bundle ?: 'unknown';
      }

      // Add a hidden field to track media bundle type for JavaScript.
      $form['media_bundle_type_tracker'] = [
        '#type' => 'hidden',
        '#value' => $media_bundle ?: '',
        '#attributes' => [
          'class' => ['media-bundle-type-tracker'],
          'data-current-bundle' => $media_bundle ?: '',
        ],
      ];
    }

    // Attach JavaScript library for dynamic updates.
    $form['#attached']['library'][] = 'varbase_media_block/media_block_link_field';

    return $form;
  }

  /**
   * Get active media view mode options.
   */
  public static function activeMediaViewModeOptions(): array {
    $active_media_view_mode_options = [];
    $media_view_mode_options = \Drupal::service('entity_display.repository')->getViewModes('media');

    $ignore_view_mode_list = [
      'media.token',
      'media.slick',
      'media.media_library',
      'media.background_media',
      'media.browser_teaser',
      'media.field_preview',
      'media.varbase_media_hero_slider',
      '_none',
    ];

    foreach ($media_view_mode_options as $media_view_mode_option) {
      if ($media_view_mode_option['status'] == TRUE
          && !in_array($media_view_mode_option['id'], $ignore_view_mode_list)) {

        $active_media_view_mode_options[$media_view_mode_option['id']] = $media_view_mode_option['label'];
      }
    }

    return $active_media_view_mode_options;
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

    if (isset($variables['elements']['content']['#block_content'])
        && $variables['elements']['content']['#block_content']->bundle() == 'varbase_media_block'
        && $variables['elements']['content']['#block_content'] instanceof BlockContentInterface) {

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
  }

  /**
   * Implements hook_preprocess_HOOK() for block.
   */
  #[Hook('preprocess_block')]
  public function preprocessBlock(&$variables): void {

    if (isset($variables['content']['field_media'])
        && isset($variables['content']['field_media_view_mode'])) {

      $block_field_media = $variables['content']['#block_content']->get('field_media');
      $block_field_media_view_mode = $variables['content']['#block_content']->get('field_media_view_mode');

      if (!is_null($block_field_media->first())) {
        $media_id = $block_field_media->first()->getValue()['target_id'];
        $media = Media::load($media_id);

        if ($media instanceof MediaInterface
          && isset($block_field_media_view_mode)
          && $block_field_media_view_mode->first() !== NULL) {

          $media_view_mode = $block_field_media_view_mode->first()
            ->getValue()['target_id'];
          $media_view_mode = str_replace('media.', '', $media_view_mode);

          $view_builder = $this->entityTypeManager
            ->getViewBuilder($media->getEntityTypeId());

          // Get the media with the selected media view mode.
          $variables['content']['field_media'] = $view_builder->view($media, $media_view_mode);

          // Assign the filed_link as media_link.
          if (isset($variables['content']['field_link'])) {
            $variables['media_link'] = $variables['content']['field_link'];
          }

        }
      }

      // Unset the media view mode field. Not to render it out in the template.
      if (isset($variables['content']['field_media_view_mode'])) {
        unset($variables['content']['field_media_view_mode']);
      }

      // Unset the link field. Not to render it out in the template.
      if (isset($variables['content']['field_link'])) {
        unset($variables['content']['field_link']);
      }

    }
    elseif (isset($variables['content']['content']['field_media'])
        && isset($variables['content']['content']['field_media_view_mode'])) {

      $block_field_media = $variables['content']['content']['#block_content']->get('field_media');
      $block_field_media_view_mode = $variables['content']['content']['#block_content']->get('field_media_view_mode');

      if (isset($block_field_media)
        && $block_field_media->first() !== NULL) {

        $media_id = $block_field_media->first()->getValue()['target_id'];
        $media = Media::load($media_id);

        if ($media instanceof MediaInterface
          && isset($block_field_media_view_mode)
          && $block_field_media_view_mode->first() !== NULL) {

          $media_view_mode = $block_field_media_view_mode->first()->getValue()['target_id'];
          $media_view_mode = str_replace('media.', '', $media_view_mode);

          $view_builder = $this->entityTypeManager->getViewBuilder($media->getEntityTypeId());

          // Get the media with the selected media view mode.
          $variables['content']['content']['field_media'] = $view_builder->view($media, $media_view_mode);

          // Assign the filed_link as media_link.
          if ($media->bundle() == 'image'
            && isset($variables['content']['content']['field_link'])) {
            $variables['media_link'] = $variables['content']['content']['field_link'];
          }

        }
      }

      // Unset the media view mode field. Not to render it out in the template.
      if (isset($variables['content']['content']['field_media_view_mode'])) {
        unset($variables['content']['content']['field_media_view_mode']);
      }

      // Unset the link field.  Not to render it out in the template.
      if (isset($variables['content']['content']['field_link'])) {
        unset($variables['content']['content']['field_link']);
      }
    }

  }

}
