<?php
/**
 * WPML Translation compatibility
 *
 * @package    Themify_Builder
 * @subpackage Themify_Builder/classes
 */

// WPML string types: 'LINE', 'TEXTAREA', 'VISUAL', 'LINK'

class Themify_Builder_WPML_Integration {

	/* cached wpml $package_data during register_strings */
	private static $package_data;

	/* Post meta key storing the WPML package WPML assigned on first scan/translation. */
	const WPML_PACKAGE_META_KEY = '_themify_builder_wpml_package';

	/* cached string translations */
	private static $translations;

	/* When true, existing modules keep translation content and only sync styling/layout. */
	private static $preserve_translation_content = false;

	/* Prevent recursive WPML hooks while saving translation Builder data. */
	private static $syncing_to_translations = false;

	/* Source post ID during layout sync (for new-module copy vs strip filter). */
	private static $layout_sync_source_post_id = 0;

	/* Last successfully synchronized source sibling orders; no translated text is stored. */
	private static $previous_source_orders = array();
	const WPML_STRUCTURE_META_KEY = '_themify_builder_wpml_source_orders_v1';
	/* Hash-only snapshots: never store original or translated text in sync metadata. */
	const WPML_REPEATER_META_KEY = '_themify_builder_wpml_repeater_snapshot_v1';
	private static $previous_source_repeaters = array();
	private static $previous_target_repeaters = array();
	private static $current_target_post_id = 0;
	private static $sync_was_ambiguous = false;

    static function init() {
		add_filter( 'wpml_page_builder_support_required', [ __CLASS__, 'wpml_page_builder_support_required' ] );
		add_action( 'wpml_page_builder_register_strings', [ __CLASS__, 'wpml_page_builder_register_strings' ], 10, 2 );
		add_action( 'wpml_page_builder_string_translated', [ __CLASS__, 'wpml_page_builder_string_translated' ], 10, 5 );
		add_action( 'themify_builder_save_data', [ __CLASS__, 'refresh_wpml_builder_strings' ], 10, 1 );
		add_action( 'themify_builder_save_data', [ __CLASS__, 'sync_builder_data_to_translations' ], 20, 1 );
		add_action( 'themify_builder_save_data', [ __CLASS__, 'register_wpml_builder_strings_after_sync' ], 30, 1 );
		add_action( 'themify_builder_save_data', [ __CLASS__, 'mark_wpml_translations_needing_update_on_save' ], 35, 1 );
		add_action( 'wpml_pb_translations_auto_updated', [ __CLASS__, 'sync_styling_after_wpml_auto_update' ], 20, 1 );
		add_filter( 'wpml_tm_translation_job_data', [ __CLASS__, 'strip_builder_static_from_translation_job' ], 10, 1 );
		add_filter( 'wpml_tm_translation_job_data', [ __CLASS__, 'exclude_raw_builder_meta_from_job' ], 99, 1 );
	}

	/** Builder JSON is structural data; only its registered package strings are translatable. */
	public static function exclude_raw_builder_meta_from_job( $package ) {
		if ( is_array( $package ) && isset( $package['contents'] ) && is_array( $package['contents'] ) ) {
			foreach ( array_keys( $package['contents'] ) as $key ) {
				if ( preg_match( '/^field-_themify_builder_settings(?:_json)?-\d+(?:-|$)/D', (string) $key ) ) {
					unset( $package['contents'][ $key ] );
				}
			}
		}
		return $package;
	}

	/** Only user-facing Search & Filter text belongs in the string package. */
	public static function is_search_filter_setting( string $key ): bool {
		return $key === 'search_filter' || strpos( $key, 'search_filter_' ) === 0;
	}

	public static function is_search_filter_text( string $key ): bool {
		return in_array( $key, [ 'search_filter_submit_text', 'search_filter_collapse_text' ], true )
			|| preg_match( '/^search_filter_fields::[^:]+::val\.label$/D', $key ) === 1;
	}

	/** Rebuild filter configuration from source, retaining labels by sortable-field ID. */
	private static function sync_search_filter_settings( array $src, array $tgt ): array {
		$original_target = $tgt;
		foreach ( array_keys( $tgt ) as $key ) {
			if ( self::is_search_filter_setting( (string) $key ) && ! in_array( $key, [ 'search_filter_submit_text', 'search_filter_collapse_text' ], true ) && ( ! array_key_exists( $key, $src ) || self::is_search_filter_text( (string) $key ) ) ) {
				unset( $tgt[ $key ] );
			}
		}
		foreach ( $src as $key => $value ) {
			if ( ! self::is_search_filter_setting( (string) $key ) || self::is_search_filter_text( (string) $key ) ) {
				continue;
			}
			$tgt[ $key ] = $value;
		}
		if ( ! isset( $src['search_filter_fields'] ) || ! is_array( $src['search_filter_fields'] ) ) {
			return $tgt;
		}
		$labels = [];
		$duplicates = [];
		foreach ( (array) ( $original_target['search_filter_fields'] ?? [] ) as $row ) {
			if ( ! is_array( $row ) || ! isset( $row['id'], $row['val']['label'] ) || ! is_string( $row['id'] ) || $row['id'] === '' || ! is_string( $row['val']['label'] ) ) {
				continue;
			}
			$id = $row['id'];
			if ( isset( $labels[ $id ] ) ) {
				$duplicates[ $id ] = true;
			}
			$labels[ $id ] = $row['val']['label'];
		}
		foreach ( $src['search_filter_fields'] as $index => $row ) {
			if ( is_array( $row ) && isset( $row['id'], $row['val'] ) && is_string( $row['id'] ) && is_array( $row['val'] ) && isset( $labels[ $row['id'] ] ) && ! isset( $duplicates[ $row['id'] ] ) ) {
				$tgt['search_filter_fields'][ $index ]['val']['label'] = $labels[ $row['id'] ];
			}
		}
		return $tgt;
	}

	/**
	 * A classic page whose body is only the Builder static copy is already covered by the Builder package.
	 */
	public static function strip_builder_static_from_translation_job( $package ) {
		if ( ! is_array( $package ) || empty( $package['contents']['body'] ) || ! is_array( $package['contents']['body'] ) ) {
			return $package;
		}
		$body = $package['contents']['body'];
		if ( empty( $body['data'] ) || ! is_string( $body['data'] ) ) {
			return $package;
		}
		$encoded = isset( $body['format'] ) && $body['format'] === 'base64';
		$content = $encoded ? base64_decode( $body['data'], true ) : $body['data'];
		if ( ! is_string( $content ) || strpos( $content, '<!--themify_builder_static-->' ) === false ) {
			return $package;
		}
		$remainder = preg_replace( '/<!--themify_builder_static-->.*?<!--\/themify_builder_static-->/s', '', $content );
		if ( ! is_string( $remainder ) || trim( $remainder ) !== '' ) {
			return $package;
		}
		$package['contents']['body']['translate'] = 0;
		return $package;
	}

	/* register Builder package */
	static function wpml_page_builder_support_required( $plugins ) {
		$plugins[] = 'Themify Builder';

		return $plugins;
	}

	static function wpml_page_builder_register_strings( $post, $package_data ) {
		if ( 'Themify Builder' === $package_data['kind'] ) {
			if ( $post instanceof WP_Post && $post->ID > 0 ) {
				update_post_meta( $post->ID, self::WPML_PACKAGE_META_KEY, $package_data );
			}
			$builder_data = ThemifyBuilder_Data_Manager::get_data( $post->ID );
			self::$package_data = $package_data;
			do_action( 'wpml_start_string_package_registration', $package_data );
			if ( is_array( $builder_data ) ) {
				foreach ( $builder_data as $row ) {
					self::recursive_register_row_translatable_fields( $row );
				}
			}
			do_action( 'wpml_delete_unused_package_strings', $package_data );
		}
	}

	static function wpml_page_builder_string_translated(
		$package_kind,
		$translated_post_id,
		$original_post,
		$string_translations,
		$lang
	) {
		if ( 'Themify Builder' !== $package_kind || ! ( $original_post instanceof WP_Post ) ) {
			return;
		}
		if ( self::$syncing_to_translations ) {
			return;
		}
		$source_data = ThemifyBuilder_Data_Manager::get_data( $original_post->ID );
		if ( empty( $source_data ) || ! is_array( $source_data ) ) {
			return;
		}
		self::$translations = self::group_string_translation_by_elementid( $string_translations, $lang );

		$target_data = ThemifyBuilder_Data_Manager::get_data( (int) $translated_post_id );
		if ( empty( $target_data ) || ! is_array( $target_data ) ) {
			foreach ( $source_data as $index => $row ) {
				$source_data[ $index ] = self::recursive_translate_fields( $row );
			}
			$data_to_save = $source_data;
		} else {
			$data_to_save = self::apply_wpml_translations_to_target_builder_data( $source_data, $target_data );
		}

		// WPML 4.9+ auto-update only applies string translations; merge styling/layout from the source post.
		self::$layout_sync_source_post_id = (int) $original_post->ID;
		self::$preserve_translation_content = true;
		$data_to_save = self::merge_source_into_translation_builder_data( $source_data, $data_to_save );
		self::$preserve_translation_content = false;
		self::$layout_sync_source_post_id = 0;

		if ( $data_to_save === $target_data ) {
			return;
		}
		ThemifyBuilder_Data_Manager::save_data(
			$data_to_save,
			(int) $translated_post_id,
			'backend',
			null,
			[ 'silent' => true ]
		);
		if ( class_exists( 'Themify_Builder_Stylesheet', false ) ) {
			Themify_Builder_Stylesheet::remove_css_files( (int) $translated_post_id );
		}
	}

	/**
	 * WPML 4.9+ Translation Auto-Update re-saves completed translations on shutdown.
	 * Re-sync styling from the source post after that text-only pass.
	 */
	public static function sync_styling_after_wpml_auto_update( int $translation_post_id ): void {
		$translation_post_id = (int) $translation_post_id;
		if ( $translation_post_id < 1 || self::$syncing_to_translations || ! defined( 'ICL_SITEPRESS_VERSION' ) ) {
			return;
		}
		$post = get_post( $translation_post_id );
		if ( ! $post ) {
			return;
		}
		$type = 'post_' . $post->post_type;
		$trid = apply_filters( 'wpml_element_trid', null, $translation_post_id, $type );
		if ( ! $trid ) {
			return;
		}
		$translations = apply_filters( 'wpml_get_element_translations', null, $trid, $type );
		if ( empty( $translations ) || ! is_array( $translations ) ) {
			return;
		}
		$default = apply_filters( 'wpml_default_language', null );
		foreach ( $translations as $lang => $t ) {
			if ( $lang === $default && is_object( $t ) && ! empty( $t->element_id ) ) {
				self::sync_builder_data_to_translations( (int) $t->element_id );
				break;
			}
		}
	}

	/**
	 * Re-register Builder strings when the default language post is saved so WPML picks up new modules/panels.
	 */
	public static function refresh_wpml_builder_strings( $post_id ) {
		$post_id = (int) $post_id;
		if ( $post_id < 1 || wp_is_post_revision( $post_id ) || ! defined( 'ICL_SITEPRESS_VERSION' ) ) {
			return;
		}
		$lang_details = apply_filters( 'wpml_post_language_details', null, $post_id );
		$default      = apply_filters( 'wpml_default_language', null );
		if ( ! is_array( $lang_details ) || empty( $lang_details['language_code'] ) || $lang_details['language_code'] !== $default ) {
			return;
		}
		$post = get_post( $post_id );
		if ( ! $post ) {
			return;
		}
		$package_data = self::get_wpml_package_data( $post_id, $post );
		self::wpml_page_builder_register_strings( $post, $package_data );
		ThemifyBuilder_Data_Manager::sync_static_content_to_post_content( $post_id );
		self::mark_wpml_translations_needing_update( $post_id );
	}

	/**
	 * Re-register strings after layout sync so WPML/ATE always sees the latest English fields.
	 */
	public static function register_wpml_builder_strings_after_sync( $post_id ) {
		$post_id = (int) $post_id;
		if ( $post_id < 1 || wp_is_post_revision( $post_id ) || ! defined( 'ICL_SITEPRESS_VERSION' ) ) {
			return;
		}
		$lang_details = apply_filters( 'wpml_post_language_details', null, $post_id );
		$default      = apply_filters( 'wpml_default_language', null );
		if ( ! is_array( $lang_details ) || empty( $lang_details['language_code'] ) || $lang_details['language_code'] !== $default ) {
			return;
		}
		$post = get_post( $post_id );
		if ( ! $post ) {
			return;
		}
		self::wpml_page_builder_register_strings( $post, self::get_wpml_package_data( $post_id, $post ) );
	}

	/**
	 * Flag translations as needing update after layout/styling sync so ATE picks up new strings.
	 */
	public static function mark_wpml_translations_needing_update_on_save( $post_id ) {
		$post_id = (int) $post_id;
		if ( $post_id < 1 || wp_is_post_revision( $post_id ) || ! defined( 'ICL_SITEPRESS_VERSION' ) ) {
			return;
		}
		$lang_details = apply_filters( 'wpml_post_language_details', null, $post_id );
		$default      = apply_filters( 'wpml_default_language', null );
		if ( ! is_array( $lang_details ) || empty( $lang_details['language_code'] ) || $lang_details['language_code'] !== $default ) {
			return;
		}
		self::mark_wpml_translations_needing_update( $post_id );
	}

	/**
	 * WPML only sets needs_update when the classic editor POST includes icl_trid.
	 * Builder AJAX saves skip that, so ATE keeps serving the old job (pencil icon).
	 */
	private static function mark_wpml_translations_needing_update( int $post_id ): void {
		global $wpdb;

		$post = get_post( $post_id );
		if ( ! $post ) {
			return;
		}

		$type = 'post_' . $post->post_type;
		$trid = apply_filters( 'wpml_element_trid', null, $post_id, $type );
		if ( ! $trid ) {
			return;
		}

		$translations = apply_filters( 'wpml_get_element_translations', null, $trid, $type );
		if ( empty( $translations ) || ! is_array( $translations ) ) {
			return;
		}

		$md5 = self::get_wpml_post_md5( $post_id );
		if ( $md5 === '' ) {
			return;
		}

		foreach ( $translations as $translation ) {
			if ( ! is_object( $translation ) || ! empty( $translation->original ) || empty( $translation->translation_id ) ) {
				continue;
			}

			$wpdb->update(
				$wpdb->prefix . 'icl_translation_status',
				[
					'needs_update' => 1,
					'md5'          => $md5,
				],
				[ 'translation_id' => (int) $translation->translation_id ],
				[ '%d', '%s' ],
				[ '%d' ]
			);
		}

		do_action( 'themify_builder_wpml_translations_marked_needing_update', $post_id, $trid, $md5 );
	}

	/**
	 * Layout sync writes empty text on translation posts; WPML can record those as completed translations.
	 * Remove empty ST rows for non-empty source strings so ATE still lists them.
	 *
	 * @param array<string, object> $translations
	 */
	private static function clear_wpml_empty_package_string_translations( int $source_post_id, array $translations, string $default_lang ): void {
		if ( ! defined( 'WPML_ST_VERSION' ) || ! apply_filters( 'themify_builder_wpml_prune_blank_string_translations', false, $source_post_id ) ) {
			return;
		}
		global $wpdb;

		$strings = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT s.id, s.value
				FROM {$wpdb->prefix}icl_strings s
				INNER JOIN {$wpdb->prefix}icl_string_packages p ON s.string_package_id = p.id
				WHERE p.kind = %s AND p.post_id = %d",
				'Themify Builder',
				$source_post_id
			)
		);

		if ( empty( $strings ) ) {
			return;
		}

		foreach ( $translations as $lang => $translation ) {
			if ( $lang === $default_lang || ! is_object( $translation ) || empty( $translation->element_id ) ) {
				continue;
			}

			foreach ( $strings as $string ) {
				if ( ! is_object( $string ) || trim( (string) $string->value ) === '' ) {
					continue;
				}

				$row = $wpdb->get_row(
					$wpdb->prepare(
						"SELECT id, value, status FROM {$wpdb->prefix}icl_string_translations
						WHERE string_id = %d AND language = %s LIMIT 1",
						(int) $string->id,
						$lang
					)
				);

				if ( ! $row || trim( (string) $row->value ) !== '' ) {
					continue;
				}

				$wpdb->delete(
					$wpdb->prefix . 'icl_string_translations',
					[ 'id' => (int) $row->id ],
					[ '%d' ]
				);
			}
		}
	}

	private static function get_wpml_post_md5( int $post_id ): string {
		global $iclTranslationManagement;

		if ( isset( $iclTranslationManagement ) && is_object( $iclTranslationManagement ) && method_exists( $iclTranslationManagement, 'post_md5' ) ) {
			return (string) $iclTranslationManagement->post_md5( $post_id );
		}

		$post = get_post( $post_id );
		if ( ! $post ) {
			return '';
		}

		$parts = [ $post->post_title, $post->post_content ];
		$builder_json = get_post_meta( $post_id, ThemifyBuilder_Data_Manager::META_KEY, true );
		if ( is_array( $builder_json ) ) {
			$parts[] = wp_json_encode( $builder_json );
		} elseif ( is_string( $builder_json ) && $builder_json !== '' ) {
			$parts[] = $builder_json;
		}

		return md5( implode( ';', $parts ) );
	}

	/**
	 * Reuse the exact WPML package identity from the first scan/translation job.
	 * Title must match WPML_PB_API_Hooks_Strategy::get_package_key() (WPML 4.9+).
	 */
	private static function get_wpml_package_default_title( int $post_id ): string {
		// WPML_PB_API_Hooks_Strategy::get_package_key() in WPML 5.4.
		return 'Page Builder Page ' . $post_id . ': Themify Builder';
	}

	private static function get_wpml_package_data( int $post_id, WP_Post $post ): array {
		$cached = get_post_meta( $post_id, self::WPML_PACKAGE_META_KEY, true );
		if ( is_array( $cached ) && ! empty( $cached['kind'] ) && array_key_exists( 'name', $cached ) ) {
			$package = $cached;
		} else {
			$package = [
				'kind'  => 'Themify Builder',
				'name'  => (string) $post_id,
				'title' => self::get_wpml_package_default_title( $post_id ),
			];
		}

		$package['kind']      = 'Themify Builder';
		$package['name']      = (string) ( $package['name'] ?? $post_id );
		$package['post_id']   = $post_id;
		$package['title']     = self::get_wpml_package_default_title( $post_id );
		$package['edit_link'] = get_edit_post_link( $post_id, 'raw' ) ?: '';
		if ( empty( $package['view_link'] ) ) {
			$package['view_link'] = get_permalink( $post_id ) ?: '';
		}

		return apply_filters( 'themify_builder_wpml_package_data', $package, $post_id, $post );
	}

	/**
	 * Push layout + styling from the source post to each translation, keeping translated text.
	 * Filters: themify_builder_wpml_sync_to_translated_posts, themify_builder_wpml_merge_styling_preserving_text,
	 * themify_builder_wpml_preserve_module_translation, themify_builder_wpml_preserved_module (merged module with styling synced),
	 * themify_builder_wpml_should_preserve_translation_content,
	 * themify_builder_wpml_strip_new_module_text (default false: new modules copy source text; silent save keeps ATE working).
	 */
	public static function sync_builder_data_to_translations( $post_id ) {
		$post_id = (int) $post_id;
		if ( $post_id < 1 || wp_is_post_revision( $post_id ) || self::$syncing_to_translations ) {
			return;
		}
		if ( ! apply_filters( 'themify_builder_wpml_sync_to_translated_posts', true, $post_id ) ) {
			return;
		}
		$post = get_post( $post_id );
		if ( ! $post ) {
			return;
		}
		$lang_details = apply_filters( 'wpml_post_language_details', null, $post_id );
		if ( ! is_array( $lang_details ) || empty( $lang_details['language_code'] ) ) {
			return;
		}
		$default = apply_filters( 'wpml_default_language', null );
		if ( ! is_string( $default ) || $default === '' || $lang_details['language_code'] !== $default ) {
			return;
		}
		$type = 'post_' . $post->post_type;
		$trid = apply_filters( 'wpml_element_trid', null, $post_id, $type );
		if ( ! $trid ) {
			return;
		}
		$translations = apply_filters( 'wpml_get_element_translations', null, $trid, $type );
		if ( empty( $translations ) || ! is_array( $translations ) ) {
			return;
		}
		$builder_data = ThemifyBuilder_Data_Manager::get_data( $post_id );
		if ( empty( $builder_data ) || ! is_array( $builder_data ) ) {
			return;
		}
		$stored_orders = get_post_meta( $post_id, self::WPML_STRUCTURE_META_KEY, true );
		self::$previous_source_orders = is_array( $stored_orders ) ? $stored_orders : array();
		$stored_repeaters = get_post_meta( $post_id, self::WPML_REPEATER_META_KEY, true );
		self::$previous_source_repeaters = is_array( $stored_repeaters ) ? $stored_repeaters : array();
		$all_targets_processed = true;
		self::$sync_was_ambiguous = false;
		$merge_text = apply_filters( 'themify_builder_wpml_merge_styling_preserving_text', true, $post_id );
		self::$syncing_to_translations        = true;
		self::$layout_sync_source_post_id     = $post_id;
		foreach ( $translations as $lang => $t ) {
			if ( $lang === $default || ! is_object( $t ) || empty( $t->element_id ) ) {
				continue;
			}
			$target_id = (int) $t->element_id;
			if ( $target_id < 1 || $target_id === $post_id ) {
				continue;
			}
			if ( ! current_user_can( 'edit_post', $target_id ) ) {
				$all_targets_processed = false;
				continue;
			}
			// An existing translation may have been edited directly. Never rewrite
			// its content even if WPML still labels it a duplicate.
			self::$preserve_translation_content = true;
			self::$current_target_post_id = $target_id;
			$stored_target_repeaters = get_post_meta( $target_id, self::WPML_REPEATER_META_KEY, true );
			self::$previous_target_repeaters = is_array( $stored_target_repeaters ) ? $stored_target_repeaters : array();
			$target_data = ThemifyBuilder_Data_Manager::get_data( $target_id );
			if ( $merge_text ) {
				if ( empty( $target_data ) || ! is_array( $target_data ) ) {
					$data_to_save = self::copy_new_builder_rows( $builder_data );
				} else {
					$data_to_save = self::merge_source_into_translation_builder_data( $builder_data, $target_data );
				}
			} else {
				$data_to_save = self::copy_new_builder_rows( $builder_data );
			}
			// Never rewrite an existing translated page or invalidate its CSS for a no-op.
			if ( isset( $target_data ) && is_array( $target_data ) && $data_to_save === $target_data ) {
				if ( ! $stored_target_repeaters ) {
					update_post_meta( $target_id, self::WPML_REPEATER_META_KEY, self::snapshot_wpml_repeaters( $target_data ) );
				}
				self::$preserve_translation_content = false;
				self::$current_target_post_id = 0;
				self::$previous_target_repeaters = array();
				continue;
			}
			// Silent save: avoid save_post/meta hooks that make WPML treat empty layout sync as translated strings.
			ThemifyBuilder_Data_Manager::save_data(
				$data_to_save,
				$target_id,
				'backend',
				null,
				[ 'silent' => true ]
			);
			if ( class_exists( 'Themify_Builder_Stylesheet', false ) ) {
				Themify_Builder_Stylesheet::remove_css_files( $target_id );
			}
			self::$preserve_translation_content = false;
			self::$current_target_post_id = 0;
			self::$previous_target_repeaters = array();
			update_post_meta( $target_id, self::WPML_REPEATER_META_KEY, self::snapshot_wpml_repeaters( $data_to_save ) );
		}
		// Record structural history only after all translations could be processed.
		// Older sites have no history: preserve their ambiguous components on first save.
		if ( $all_targets_processed && ! self::$sync_was_ambiguous ) {
			update_post_meta( $post_id, self::WPML_STRUCTURE_META_KEY, self::snapshot_wpml_sibling_orders( $builder_data ) );
			update_post_meta( $post_id, self::WPML_REPEATER_META_KEY, self::snapshot_wpml_repeaters( $builder_data ) );
		}
		self::$previous_source_orders = array();
		self::$previous_source_repeaters = array();
		self::$previous_target_repeaters = array();
		self::$current_target_post_id = 0;
		self::$sync_was_ambiguous = false;
		self::clear_wpml_empty_package_string_translations( $post_id, $translations, $default );
		self::$syncing_to_translations    = false;
		self::$layout_sync_source_post_id = 0;
	}

	/**
	 * Detect WPML duplicate translations that should keep their own Builder text.
	 */
	private static function should_preserve_translation_content( int $src_id, int $tgt_id, $translation = null ): bool {
		$preserve = apply_filters( 'themify_builder_wpml_should_preserve_translation_content', null, $src_id, $tgt_id, $translation );
		if ( is_bool( $preserve ) ) {
			return $preserve;
		}

		if ( self::builder_posts_have_different_text_content( $src_id, $tgt_id ) ) {
			return true;
		}

		if ( defined( 'ICL_TM_COMPLETE' ) && is_object( $translation ) && isset( $translation->status ) && (int) $translation->status === ICL_TM_COMPLETE ) {
			return true;
		}

		$duplicate_of = get_post_meta( $tgt_id, '_icl_lang_duplicate_of', true );
		if ( ! empty( $duplicate_of ) && (int) $duplicate_of === $src_id ) {
			return false;
		}

		return true;
	}

	private static function builder_posts_have_different_text_content( int $src_id, int $tgt_id ): bool {
		$src_data = ThemifyBuilder_Data_Manager::get_data( $src_id );
		$tgt_data = ThemifyBuilder_Data_Manager::get_data( $tgt_id );
		if ( empty( $src_data ) || ! is_array( $src_data ) || empty( $tgt_data ) || ! is_array( $tgt_data ) ) {
			return false;
		}

		$src_text = trim( ThemifyBuilder_Data_Manager::_get_all_builder_text_content( $src_data ) );
		$tgt_text = trim( ThemifyBuilder_Data_Manager::_get_all_builder_text_content( $tgt_data ) );
		if ( $src_text === '' || $tgt_text === '' ) {
			return false;
		}

		return self::normalize_wpml_translatable_value( $src_text ) !== self::normalize_wpml_translatable_value( $tgt_text );
	}

	/* Walk source rows; merge styling/text by element_id, or by index when WPML regenerated IDs. */
	private static function merge_source_into_translation_builder_data( array $source, array $target ): array {
		return self::reconcile_wpml_component_collection( $source, $target, 'merge_wpml_row', 'copy_new_builder_row' );
	}

	/**
	 * Capture sibling relationships without storing translated content or whole layouts.
	 * A source reorder is safe to propagate only if the translation still has the
	 * same relative order as the last successfully processed source version.
	 */
	/**
	 * A repeater has no stable row IDs in older Builder content. Record hashes
	 * of the complete rows, for each containing module, so a pure reorder can
	 * be distinguished from edits without touching the text on a translation.
	 */
	private static function snapshot_wpml_repeaters( array $data ): array {
		$out = array();
		self::collect_wpml_repeaters( $data, $out );
		return $out;
	}

	private static function collect_wpml_repeaters( $node, array &$out ): void {
		if ( ! is_array( $node ) ) {
			return;
		}
		if ( ! empty( $node['element_id'] ) && ! empty( $node['mod_name'] ) && ! empty( $node['mod_settings'] ) && is_array( $node['mod_settings'] ) ) {
			$module_id = (string) $node['element_id'];
			foreach ( $node['mod_settings'] as $key => $items ) {
				if ( self::is_wpml_repeater_collection( $items ) ) {
					$out[ $module_id . '::' . $key ] = self::wpml_repeater_hashes( $items );
				}
			}
		}
		foreach ( $node as $value ) {
			if ( is_array( $value ) ) {
				self::collect_wpml_repeaters( $value, $out );
			}
		}
	}

	private static function is_wpml_repeater_collection( $items ): bool {
		return is_array( $items ) && ! empty( $items ) && array_keys( $items ) === range( 0, count( $items ) - 1 ) && is_array( reset( $items ) );
	}

	private static function wpml_repeater_hashes( array $items ): array {
		return array_map( static function( $item ) { return hash( 'sha256', wp_json_encode( $item ) ); }, array_values( $items ) );
	}

	private static function wpml_same_repeater_hashes( array $a, array $b ): bool {
		$a = array_count_values( $a );
		$b = array_count_values( $b );
		ksort( $a );
		ksort( $b );
		return $a === $b;
	}

	/**
	 * Reorder only when the source rows are unchanged except for their order,
	 * and the translated rows are exactly as saved by the last synchronization.
	 * Any direct translation edit or duplicate source rows makes mapping unsafe.
	 */
	private static function reorder_legacy_wpml_repeater( array $src, array $tgt, string $module_id, string $key ): array {
		$history_key = $module_id . '::' . $key;
		$previous_src = self::$previous_source_repeaters[ $history_key ] ?? array();
		$previous_tgt = self::$previous_target_repeaters[ $history_key ] ?? array();
		if ( ! $previous_src || ! $previous_tgt || count( $src ) !== count( $tgt ) || count( $src ) !== count( $previous_src ) || count( $tgt ) !== count( $previous_tgt ) ) {
			return $tgt;
		}
		$current_src = self::wpml_repeater_hashes( $src );
		if ( count( array_unique( $previous_src ) ) !== count( $previous_src ) ||
			self::wpml_repeater_hashes( $tgt ) !== $previous_tgt ||
			! self::wpml_same_repeater_hashes( $current_src, $previous_src ) ) {
			return $tgt;
		}
		$sorted = array();
		foreach ( $current_src as $fingerprint ) {
			$old_index = array_search( $fingerprint, $previous_src, true );
			$sorted[] = $tgt[ $old_index ];
		}
		return $sorted;
	}

	private static function snapshot_wpml_sibling_orders( array $data ): array {
		$orders = array();
		self::collect_wpml_sibling_orders( $data, $orders );
		return $orders;
	}

	private static function collect_wpml_sibling_orders( array $data, array &$orders ): void {
		$ids = array();
		foreach ( $data as $item ) {
			if ( ! is_array( $item ) || empty( $item['element_id'] ) ) {
				$ids = array();
				break;
			}
			$ids[] = (string) $item['element_id'];
		}
		if ( $ids && count( $ids ) === count( array_unique( $ids ) ) ) {
			foreach ( $ids as $id ) {
				$orders[ $id ] = $ids;
			}
		}
		foreach ( $data as $item ) {
			if ( ! is_array( $item ) ) {
				continue;
			}
			self::collect_wpml_sibling_orders( $item, $orders );
		}
	}

	/**
	 * Reconcile by stable element IDs only. Never guess by position, including
	 * during ATE processing: two Text modules can be reordered with matching types.
	 * Translation-only nodes and deleted source nodes remain by default. Removing
	 * matched source deletions is opt-in because it destroys translated content.
	 */
	private static function reconcile_wpml_component_collection( array $source, array $target, string $merge, string $create, bool $allow_ate_index_match = false ): array {
		if ( ! $target ) {
			$out = array();
			foreach ( $source as $item ) {
				$out[] = self::$create( $item );
			}
			return $out;
		}
		$source_ids = array();
		$target_ids = array();
		foreach ( $source as $i => $item ) {
			if ( is_array( $item ) && ! empty( $item['element_id'] ) ) {
				$id = (string) $item['element_id'];
				if ( isset( $source_ids[ $id ] ) ) {
					self::$sync_was_ambiguous = true;
					return $target; // Duplicate identity: do not guess.
				}
				$source_ids[ $id ] = $i;
			}
		}
		foreach ( $target as $i => $item ) {
			if ( is_array( $item ) && ! empty( $item['element_id'] ) ) {
				$id = (string) $item['element_id'];
				if ( isset( $target_ids[ $id ] ) ) {
					self::$sync_was_ambiguous = true;
					return $target;
				}
				$target_ids[ $id ] = $i;
			}
		}
		$source_only = array_diff_key( $source_ids, $target_ids );
		$target_only = array_diff_key( $target_ids, $source_ids );
		$ambiguous  = ( $source_only && $target_only ) || ( $source_only && ! $target_ids );
		// With a previous snapshot, a genuinely new source ID and a known
		// translation-only ID need not block one another. Without history,
		// keep the conservative ambiguity protection.
		if ( $ambiguous && $source_only && $target_only && self::$previous_source_orders ) {
			$known_parent = false;
			foreach ( array_intersect_key( $source_ids, $target_ids ) as $id => $index ) {
				if ( isset( self::$previous_source_orders[ $id ] ) ) {
					$known_parent = true;
					break;
				}
			}
			if ( $known_parent ) {
				$genuinely_new = true;
				foreach ( array_keys( $source_only ) as $id ) {
					if ( isset( self::$previous_source_orders[ $id ] ) ) {
						$genuinely_new = false;
						break;
					}
				}
				$ambiguous = ! $genuinely_new;
			}
		}
		if ( $ambiguous ) {
			self::$sync_was_ambiguous = true;
		}
		$out = $target;
		$used_source = array();
		foreach ( $target as $index => $item ) {
			if ( ! is_array( $item ) || empty( $item['element_id'] ) ) {
				continue;
			}
			$id = (string) $item['element_id'];
			if ( ! isset( $source_ids[ $id ] ) ) {
				continue;
			}
			$src_index = $source_ids[ $id ];
			if ( isset( $source[ $src_index ]['mod_name'], $item['mod_name'] ) && $source[ $src_index ]['mod_name'] !== $item['mod_name'] ) {
				self::$sync_was_ambiguous = true;
				return $target;
			}
			$used_source[ $src_index ] = true;
			$out[ $index ] = self::$merge( $source[ $src_index ], $item );
		}
		foreach ( $source as $index => $item ) {
			if ( ! $ambiguous && ! isset( $used_source[ $index ] ) ) {
				$out[] = self::$create( $item );
			}
		}

		// Source deletions are not enough proof that a translated-only item is
		// disposable. Require an old source record AND explicit site opt-in.
		if ( $target_only && apply_filters( 'themify_builder_wpml_remove_deleted_components', true, self::$layout_sync_source_post_id ) ) {
			foreach ( $out as $index => $item ) {
				$id = is_array( $item ) ? (string) ( $item['element_id'] ?? '' ) : '';
				if ( $id !== '' && isset( $target_only[ $id ], self::$previous_source_orders[ $id ] ) ) {
					unset( $out[ $index ] );
				}
			}
		}

		// Propagate order only if every resulting item has a stable identity,
		// none is translation-only, and the target matches the *previous* source
		// order. Otherwise preserve independently arranged translations.
		if ( ! $target_only && $source_ids && count( $source_ids ) === count( $source ) && ! $ambiguous ) {
			$previous = array();
			foreach ( $target_ids as $id => $index ) {
				if ( isset( self::$previous_source_orders[ $id ] ) ) {
					$previous = self::$previous_source_orders[ $id ];
					break;
				}
			}
			if ( $previous ) {
				$matched_current = array_values( array_intersect( array_keys( $source_ids ), array_keys( $target_ids ) ) );
				$matched_target  = array_values( array_intersect( array_keys( $target_ids ), array_keys( $source_ids ) ) );
				$matched_prev    = array_values( array_intersect( $previous, array_keys( $target_ids ) ) );
				if ( $matched_target === $matched_prev && count( $matched_current ) === count( $target_ids ) ) {
					$by_id = array();
					foreach ( $out as $item ) {
						if ( is_array( $item ) && ! empty( $item['element_id'] ) ) {
							$by_id[ (string) $item['element_id'] ] = $item;
						}
					}
					if ( count( $by_id ) === count( $source ) ) {
						$out = array();
						foreach ( $source as $item ) {
							$out[] = $by_id[ (string) $item['element_id'] ];
						}
					}
				}
			}
		}
		return array_values( $out );
	}

	/**
	 * @return array<string, array>
	 */
	private static function index_builder_components_by_element_id( array $items ): array {
		$map = [];
		foreach ( $items as $item ) {
			if ( is_array( $item ) && ! empty( $item['element_id'] ) ) {
				$map[ (string) $item['element_id'] ] = $item;
			}
		}
		return $map;
	}

	private static function find_matching_builder_component( array $src_item, array $tgt_items, int $index, array $tgt_map ): ?array {
		$eid = isset( $src_item['element_id'] ) ? (string) $src_item['element_id'] : '';
		if ( $eid !== '' && isset( $tgt_map[ $eid ] ) ) {
			return $tgt_map[ $eid ];
		}
		if ( ! isset( $tgt_items[ $index ] ) || ! is_array( $tgt_items[ $index ] ) ) {
			return null;
		}
		$candidate = $tgt_items[ $index ];
		if ( isset( $src_item['mod_name'], $candidate['mod_name'] ) && $src_item['mod_name'] !== $candidate['mod_name'] ) {
			return null;
		}
		return $candidate;
	}

	private static function merge_wpml_row( array $src_row, array $tgt_row ): array {
		$merged = array_replace( $tgt_row, $src_row );
		if ( ! empty( $tgt_row['element_id'] ) ) {
			$merged['element_id'] = $tgt_row['element_id'];
		}
		if ( isset( $src_row['styling'] ) || isset( $tgt_row['styling'] ) ) {
			$merged['styling'] = self::merge_component_styling_for_wpml( isset( $src_row['styling'] ) && is_array( $src_row['styling'] ) ? $src_row['styling'] : [], isset( $tgt_row['styling'] ) && is_array( $tgt_row['styling'] ) ? $tgt_row['styling'] : [] );
		}
		if ( isset( $src_row['cols'] ) || isset( $tgt_row['cols'] ) ) {
			$merged['cols'] = self::merge_wpml_cols( isset( $src_row['cols'] ) && is_array( $src_row['cols'] ) ? $src_row['cols'] : [], isset( $tgt_row['cols'] ) && is_array( $tgt_row['cols'] ) ? $tgt_row['cols'] : [] );
		}
		return $merged;
	}

	private static function merge_wpml_cols( array $src_cols, array $tgt_cols ): array {
		return self::reconcile_wpml_component_collection( $src_cols, $tgt_cols, 'merge_wpml_col', 'copy_new_builder_col' );
	}

	private static function merge_wpml_col( array $src_col, array $tgt_col ): array {
		$merged = array_replace( $tgt_col, $src_col );
		if ( ! empty( $tgt_col['element_id'] ) ) {
			$merged['element_id'] = $tgt_col['element_id'];
		}
		if ( isset( $src_col['styling'] ) || isset( $tgt_col['styling'] ) ) {
			$merged['styling'] = self::merge_component_styling_for_wpml( isset( $src_col['styling'] ) && is_array( $src_col['styling'] ) ? $src_col['styling'] : [], isset( $tgt_col['styling'] ) && is_array( $tgt_col['styling'] ) ? $tgt_col['styling'] : [] );
		}
		if ( isset( $src_col['modules'] ) || isset( $tgt_col['modules'] ) ) {
			$merged['modules'] = self::merge_wpml_modules( isset( $src_col['modules'] ) && is_array( $src_col['modules'] ) ? $src_col['modules'] : [], isset( $tgt_col['modules'] ) && is_array( $tgt_col['modules'] ) ? $tgt_col['modules'] : [] );
		}
		return $merged;
	}

	private static function merge_wpml_modules( array $src_modules, array $tgt_modules ): array {
		return self::reconcile_wpml_component_collection( $src_modules, $tgt_modules, 'merge_wpml_module', 'copy_new_builder_module' );
	}

	private static function merge_wpml_module( array $src_mod, array $tgt_mod ): array {
		$preserved = self::module_has_preserved_translation( $src_mod, $tgt_mod );

		$merged = array_replace( $tgt_mod, $src_mod );
		if ( ! empty( $tgt_mod['element_id'] ) ) {
			$merged['element_id'] = $tgt_mod['element_id'];
		}
		if ( isset( $src_mod['styling'] ) || isset( $tgt_mod['styling'] ) ) {
			$merged['styling'] = self::merge_component_styling_for_wpml( isset( $src_mod['styling'] ) && is_array( $src_mod['styling'] ) ? $src_mod['styling'] : [], isset( $tgt_mod['styling'] ) && is_array( $tgt_mod['styling'] ) ? $tgt_mod['styling'] : [] );
		}
		if ( isset( $src_mod['cols'] ) || isset( $tgt_mod['cols'] ) ) {
			$merged['cols'] = self::merge_wpml_cols( isset( $src_mod['cols'] ) && is_array( $src_mod['cols'] ) ? $src_mod['cols'] : [], isset( $tgt_mod['cols'] ) && is_array( $tgt_mod['cols'] ) ? $tgt_mod['cols'] : [] );
		}
		if ( isset( $src_mod['mod_name'] ) ) {
			$merged['mod_settings'] = $preserved
				? self::merge_wpml_module_settings_preserve_content( $src_mod, $tgt_mod )
				: self::merge_wpml_module_settings( $src_mod, $tgt_mod );
		}

		if ( isset( $merged['mod_settings'] ) && is_array( $merged['mod_settings'] ) ) {
			$filter_target = $merged['mod_settings'];
			if ( isset( $tgt_mod['mod_settings']['search_filter_fields'] ) ) {
				$filter_target['search_filter_fields'] = $tgt_mod['mod_settings']['search_filter_fields'];
			} else {
				unset( $filter_target['search_filter_fields'] );
			}
			$merged['mod_settings'] = self::sync_search_filter_settings( $src_mod['mod_settings'] ?? [], $filter_target );
		}

		if ( $preserved ) {
			$merged = apply_filters( 'themify_builder_wpml_preserved_module', $merged, $src_mod, $tgt_mod );
		}

		return $merged;
	}

	/**
	 * Skip layout sync for modules whose translation already has customized text content.
	 */
	private static function module_has_preserved_translation( array $src_mod, array $tgt_mod ): bool {
		if ( self::$preserve_translation_content ) {
			return true;
		}

		$mod_name = isset( $src_mod['mod_name'] ) ? $src_mod['mod_name'] : '';
		if ( $mod_name === '' || $mod_name !== ( $tgt_mod['mod_name'] ?? '' ) ) {
			return false;
		}

		$preserve = apply_filters( 'themify_builder_wpml_preserve_module_translation', null, $src_mod, $tgt_mod );
		if ( is_bool( $preserve ) ) {
			return $preserve;
		}

		return self::module_translatable_content_differs( $src_mod, $tgt_mod );
	}

	private static function module_translatable_content_differs( array $src_mod, array $tgt_mod ): bool {
		if ( self::module_translatable_fields_differs( $src_mod, $tgt_mod ) ) {
			return true;
		}

		$src_nested = self::flatten_modules_in_mod( $src_mod );
		$tgt_nested = self::flatten_modules_in_mod( $tgt_mod );
		foreach ( $src_nested as $element_id => $src_nested_mod ) {
			if ( ! isset( $tgt_nested[ $element_id ] ) ) {
				continue;
			}
			if ( self::module_translatable_fields_differs( $src_nested_mod, $tgt_nested[ $element_id ] ) ) {
				return true;
			}
		}

		return false;
	}

	private static function module_translatable_fields_differs( array $src_mod, array $tgt_mod ): bool {
		$mod_name = isset( $src_mod['mod_name'] ) ? $src_mod['mod_name'] : '';
		$module_class = $mod_name !== '' ? self::get_module( $mod_name ) : null;
		if ( ! $module_class || ! method_exists( $module_class, 'get_translatable_fields' ) ) {
			return false;
		}

		$src_fields = self::index_wpml_translatable_fields( $module_class::get_translatable_fields( $src_mod, $module_class ) );
		$tgt_fields = self::index_wpml_translatable_fields( $module_class::get_translatable_fields( $tgt_mod, $module_class ) );

		foreach ( $tgt_fields as $field_id => $tgt_value ) {
			if ( ! array_key_exists( $field_id, $src_fields ) ) {
				if ( self::has_non_empty_translatable_value( $tgt_value ) ) {
					return true;
				}
				continue;
			}
			if ( self::normalize_wpml_translatable_value( $tgt_value ) !== self::normalize_wpml_translatable_value( $src_fields[ $field_id ] ) ) {
				return true;
			}
		}

		return false;
	}

	private static function index_wpml_translatable_fields( array $fields ): array {
		$indexed = [];
		foreach ( $fields as $field ) {
			if ( ! empty( $field['id'] ) && array_key_exists( 'value', $field ) ) {
				$indexed[ $field['id'] ] = $field['value'];
			}
		}
		return $indexed;
	}

	private static function has_non_empty_translatable_value( $value ): bool {
		return self::normalize_wpml_translatable_value( $value ) !== '';
	}

	private static function normalize_wpml_translatable_value( $value ): string {
		if ( ! is_scalar( $value ) ) {
			return '';
		}
		return trim( wp_strip_all_tags( (string) $value ) );
	}

	/**
	 * @return array<string, array>
	 */
	private static function flatten_modules_in_mod( array $mod ): array {
		$map = [];
		if ( ! empty( $mod['cols'] ) && is_array( $mod['cols'] ) ) {
			foreach ( $mod['cols'] as $col ) {
				if ( ! empty( $col['modules'] ) && is_array( $col['modules'] ) ) {
					foreach ( $col['modules'] as $nested_mod ) {
						$map = array_merge( $map, self::flatten_modules_in_mod( $nested_mod ) );
					}
				}
			}
		}

		$mod_name = $mod['mod_name'] ?? '';
		$ms       = isset( $mod['mod_settings'] ) && is_array( $mod['mod_settings'] ) ? $mod['mod_settings'] : [];
		foreach ( self::collect_nested_builder_rows( $mod_name, $ms ) as $row ) {
			$map = array_merge( $map, self::flatten_modules_in_row( $row ) );
		}

		return $map;
	}

	/**
	 * @return array<string, array>
	 */
	private static function flatten_modules_in_row( array $row ): array {
		$map = [];
		if ( empty( $row['cols'] ) || ! is_array( $row['cols'] ) ) {
			return $map;
		}
		foreach ( $row['cols'] as $col ) {
			if ( empty( $col['modules'] ) || ! is_array( $col['modules'] ) ) {
				continue;
			}
			foreach ( $col['modules'] as $mod ) {
				if ( ! empty( $mod['element_id'] ) ) {
					$map[ $mod['element_id'] ] = $mod;
				}
				$map = array_merge( $map, self::flatten_modules_in_mod( $mod ) );
			}
		}
		return $map;
	}

	/**
	 * Keep translated mod_settings; apply styling and other non-translatable settings from the source.
	 */
	private static function merge_wpml_module_settings_preserve_content( array $src_module, array $tgt_module ): array {
		$src_ms = isset( $src_module['mod_settings'] ) && is_array( $src_module['mod_settings'] ) ? $src_module['mod_settings'] : [];
		$tgt_ms = isset( $tgt_module['mod_settings'] ) && is_array( $tgt_module['mod_settings'] ) ? $tgt_module['mod_settings'] : [];

		if ( empty( $src_ms ) ) {
			return $tgt_ms;
		}
		if ( empty( $tgt_ms ) ) {
			return $src_ms;
		}

		$mod_name  = $src_module['mod_name'] ?? '';
		$protected = self::get_protected_translatable_field_ids( $tgt_module, $mod_name );
		$merged    = $tgt_ms;

		foreach ( $src_ms as $key => $src_value ) {
			if ( self::is_protected_mod_setting_key( $key, $protected ) ) {
				continue;
			}
			if ( is_array( $src_value ) ) {
				$tgt_value = isset( $tgt_ms[ $key ] ) && is_array( $tgt_ms[ $key ] ) ? $tgt_ms[ $key ] : [];
				// Table cells are translatable content, not a layout token. Handle
				// them before generic styling keys so a source save cannot undo ATE.
				if ( $mod_name === 'table' && $key === 'table_content' ) {
					$merged[ $key ] = self::merge_table_content_preserve_content( $src_value, $tgt_value, $protected );
				} elseif ( self::is_wpml_sync_setting_key( (string) $key ) ) {
					$merged[ $key ] = $src_value;
				} elseif ( self::is_nested_mod_setting_key( $key, $mod_name ) ) {
					$merged[ $key ] = self::merge_nested_mod_settings_preserve_content( $src_value, $tgt_value, $key, $mod_name, (string) ( $src_module['element_id'] ?? '' ) );
				} elseif ( self::mod_setting_key_has_nested_protected_fields( $key, $protected ) ) {
					$merged[ $key ] = self::merge_repeatable_mod_settings_preserve_content( $src_value, $tgt_value, $key, $protected, (string) ( $src_module['element_id'] ?? '' ) );
				} else {
					$merged[ $key ] = self::merge_unclassified_setting_array( $src_value, $tgt_value );
				}
			} elseif ( isset( $tgt_ms[ $key ] ) && self::should_keep_unregistered_translation( (string) $key, $src_value, $tgt_ms[ $key ] ) ) {
				continue;
			} else {
				$merged[ $key ] = $src_value;
			}
		}

		foreach ( [ '_tooltip', '_link' ] as $shared_k ) {
			if ( array_key_exists( $shared_k, $tgt_ms ) ) {
				$merged[ $shared_k ] = $tgt_ms[ $shared_k ];
			}
		}

		return $merged;
	}

	/**
	 * @return array<string, true>
	 */
	private static function get_protected_translatable_field_ids( array $module, string $mod_name ): array {
		$protected    = [];
		$module_class = $mod_name !== '' ? self::get_module( $mod_name ) : null;
		if ( ! $module_class || ! method_exists( $module_class, 'get_translatable_fields' ) ) {
			return $protected;
		}
		foreach ( $module_class::get_translatable_fields( $module, $module_class ) as $field ) {
			if ( ! empty( $field['id'] ) ) {
				$protected[ $field['id'] ] = true;
			}
		}
		return $protected;
	}

	private static function is_protected_mod_setting_key( string $key, array $protected ): bool {
		return isset( $protected[ $key ] );
	}

	private static function mod_setting_key_has_nested_protected_fields( string $key, array $protected ): bool {
		$prefix = $key . '::';
		foreach ( array_keys( $protected ) as $field_id ) {
			if ( strpos( $field_id, $prefix ) === 0 ) {
				return true;
			}
		}
		return false;
	}

	private static function is_protected_repeater_sub_field( string $repeater_key, $index, string $sub_key, array $protected ): bool {
		if ( isset( $protected[ $repeater_key . '::' . $index . '::' . $sub_key ] ) ) {
			return true;
		}
		if ( isset( $protected[ $sub_key . '-' . $index ] ) ) {
			return true;
		}
		return false;
	}

	/**
	 * Registered translatable fields are already kept by the caller.
	 * Known styling and layout keys always come from the source.
	 * Any other differing value stays on the translation.
	 */
	private static function should_keep_unregistered_translation( string $key, $src_value, $tgt_value ): bool {
		if ( ! is_string( $src_value ) || ! is_string( $tgt_value ) || $src_value === $tgt_value ) {
			return false;
		}
		return ! self::is_wpml_sync_setting_key( $key );
	}

	private static function is_wpml_sync_setting_key( string $key ): bool {
		if ( $key === '' || strpos( $key, 'breakpoint_' ) === 0 || substr( $key, -5 ) === '_unit' ) {
			return $key !== '';
		}
		$map  = self::wpml_setting_key_map();
		$base = self::wpml_setting_key_base( $key );
		if ( isset( $map['text'][ $base ] ) ) {
			return false;
		}
		return isset( $map['sync'][ $base ] );
	}

	private static function wpml_setting_key_base( string $key ): string {
		foreach ( array( '_tablet_landscape', '_mobile', '_tablet', '_desktop' ) as $suffix ) {
			if ( substr( $key, -strlen( $suffix ) ) === $suffix ) {
				return substr( $key, 0, -strlen( $suffix ) );
			}
		}
		return $key;
	}

	/**
	 * @return array{sync: array<string, true>, text: array<string, true>}
	 */
	private static function wpml_setting_key_map(): array {
		static $map = null;
		if ( $map === null ) {
			$loaded = include __DIR__ . '/wpml-setting-keys.php';
			$map    = is_array( $loaded ) ? $loaded : array( 'sync' => array(), 'text' => array() );
		}
		return $map;
	}

	private static function merge_unclassified_setting_array( array $src, array $tgt ): array {
		// An array of repeater rows with no stable IDs must not be merged by
		// numeric index, even when individual cell values look like styling.
		if ( $tgt && $src && array_keys( $src ) === range( 0, count( $src ) - 1 ) && is_array( reset( $src ) ) ) {
			return $tgt;
		}
		$out = $tgt;
		foreach ( $src as $key => $src_value ) {
			$key_name  = (string) $key;
			$tgt_value = $tgt[ $key ] ?? null;
			if ( is_array( $src_value ) ) {
				if ( self::is_wpml_sync_setting_key( $key_name ) ) {
					$out[ $key ] = $src_value;
				} else {
					$out[ $key ] = self::merge_unclassified_setting_array( $src_value, is_array( $tgt_value ) ? $tgt_value : array() );
				}
				continue;
			}
			if ( self::should_keep_unregistered_translation( $key_name, $src_value, $tgt_value ) ) {
				continue;
			}
			$out[ $key ] = $src_value;
		}
		return $out;
	}

	/**
	 * Preserve translated cells in repeatable Builder settings (buttons, slider, mosaic, etc.).
	 */
	private static function merge_repeatable_mod_settings_preserve_content( array $src_items, array $tgt_items, string $repeater_key, array $protected, string $module_id = '' ): array {
		if ( ! $tgt_items ) {
			return $src_items;
		}
		// Legacy repeaters normally have no persistent row IDs. An index is not
		// an identity: reordering tabs/buttons can attach a translation to the
		// wrong row. Preserve their existing target data without guessing.
		$source_ids = array();
		$target_ids = array();
		foreach ( $src_items as $item ) {
			if ( ! is_array( $item ) || empty( $item['element_id'] ) ) {
				return self::reorder_legacy_wpml_repeater( $src_items, $tgt_items, $module_id, $repeater_key );
			}
			$source_ids[] = (string) $item['element_id'];
		}
		foreach ( $tgt_items as $item ) {
			if ( ! is_array( $item ) || empty( $item['element_id'] ) ) {
				return self::reorder_legacy_wpml_repeater( $src_items, $tgt_items, $module_id, $repeater_key );
			}
			$target_ids[] = (string) $item['element_id'];
		}
		if ( count( $source_ids ) !== count( array_unique( $source_ids ) ) || count( $target_ids ) !== count( array_unique( $target_ids ) ) ) {
			return $tgt_items;
		}
		// IDs are reliable, but a repeatable field's schema can be arbitrary;
		// keep translated rows and only update explicitly classified styling.
		$by_source = array_combine( $source_ids, array_values( $src_items ) );
		$out = $tgt_items;
		foreach ( $out as $index => $item ) {
			$id = (string) $item['element_id'];
			if ( ! isset( $by_source[ $id ] ) ) {
				continue;
			}
			foreach ( $by_source[ $id ] as $key => $value ) {
				if ( self::is_wpml_sync_setting_key( (string) $key ) ) {
					$out[ $index ][ $key ] = $value;
				}
			}
		}
		return $out;
	}

	/**
	 * Preserve translated table cells while syncing structure/styling from the source.
	 */
	private static function merge_table_content_preserve_content( array $src_table, array $tgt_table, array $protected ): array {
		// Table row/column indices can change without stable cell identity. Keeping
		// the translated table is safer than attaching text to an unrelated cell.
		return $tgt_table ? $tgt_table : $src_table;
	}

	private static function is_nested_mod_setting_key( string $key, string $mod_name ): bool {
		if ( in_array( $key, [ 'builder_content', 'toggle1', 'toggle2', 'content_accordion', 'tab_content_tab' ], true ) ) {
			return true;
		}
		return false;
	}

	private static function merge_nested_mod_settings_preserve_content( array $src_value, array $tgt_value, string $key, string $mod_name, string $module_id = '' ): array {
		if ( in_array( $key, [ 'builder_content', 'toggle1', 'toggle2' ], true ) ) {
			return self::merge_source_into_translation_builder_data( $src_value, $tgt_value );
		}

		if ( ! $tgt_value ) {
			return $src_value;
		}
		$source_by_id = array();
		foreach ( $src_value as $src_item ) {
			if ( ! is_array( $src_item ) || empty( $src_item['element_id'] ) ) {
				return self::reorder_legacy_wpml_repeater( $src_value, $tgt_value, $module_id, $key );
			}
			$source_by_id[ (string) $src_item['element_id'] ] = $src_item;
		}
		$out = $tgt_value;
		foreach ( $tgt_value as $index => $tgt_item ) {
			if ( ! is_array( $tgt_item ) || empty( $tgt_item['element_id'] ) ) {
				return self::reorder_legacy_wpml_repeater( $src_value, $tgt_value, $module_id, $key );
			}
			$id = (string) $tgt_item['element_id'];
			if ( ! isset( $source_by_id[ $id ] ) ) {
				continue;
			}
			foreach ( $source_by_id[ $id ] as $sub_key => $src_sub_value ) {
				if ( $sub_key === 'builder_content' && is_array( $src_sub_value ) ) {
					$target_content = isset( $tgt_item[ $sub_key ] ) && is_array( $tgt_item[ $sub_key ] ) ? $tgt_item[ $sub_key ] : array();
					$out[ $index ][ $sub_key ] = self::merge_source_into_translation_builder_data( $src_sub_value, $target_content );
				} elseif ( self::is_wpml_sync_setting_key( (string) $sub_key ) ) {
					$out[ $index ][ $sub_key ] = $src_sub_value;
				}
			}
		}
		return $out;
	}

	/**
	 * Copy a new row/col/module from the source layout. Text is included by default; silent sync keeps ATE working.
	 * Filter themify_builder_wpml_strip_new_module_text to restore empty-text sync.
	 */
	private static function should_strip_new_module_text(): bool {
		return (bool) apply_filters(
			'themify_builder_wpml_strip_new_module_text',
			false,
			self::$layout_sync_source_post_id
		);
	}

	private static function copy_new_builder_rows( array $rows ): array {
		if ( ! self::should_strip_new_module_text() ) {
			return $rows;
		}
		return self::strip_translatable_content_from_builder_rows( $rows );
	}

	private static function copy_new_builder_row( array $row ): array {
		if ( ! self::should_strip_new_module_text() ) {
			return $row;
		}
		return self::strip_translatable_content_from_builder_row( $row );
	}

	private static function copy_new_builder_col( array $col ): array {
		if ( ! self::should_strip_new_module_text() ) {
			return $col;
		}
		return self::strip_translatable_content_from_builder_col( $col );
	}

	private static function copy_new_builder_module( array $module ): array {
		if ( ! self::should_strip_new_module_text() ) {
			return $module;
		}
		return self::strip_module_translatable_content( $module );
	}

	private static function strip_translatable_content_from_builder_row( array $row ): array {
		if ( ! empty( $row['styling'] ) && is_array( $row['styling'] ) ) {
			$row['styling'] = self::strip_shared_styling_text( $row['styling'] );
		}
		if ( ! empty( $row['cols'] ) && is_array( $row['cols'] ) ) {
			foreach ( $row['cols'] as $index => $col ) {
				$row['cols'][ $index ] = self::strip_translatable_content_from_builder_col( $col );
			}
		}
		return $row;
	}

	private static function strip_translatable_content_from_builder_col( array $col ): array {
		if ( ! empty( $col['styling'] ) && is_array( $col['styling'] ) ) {
			$col['styling'] = self::strip_shared_styling_text( $col['styling'] );
		}
		if ( ! empty( $col['modules'] ) && is_array( $col['modules'] ) ) {
			foreach ( $col['modules'] as $index => $mod ) {
				$col['modules'][ $index ] = self::strip_module_translatable_content( $mod );
			}
		}
		return $col;
	}

	private static function strip_translatable_content_from_builder_rows( array $rows ): array {
		$out = [];
		foreach ( $rows as $row ) {
			if ( is_array( $row ) ) {
				$out[] = self::strip_translatable_content_from_builder_row( $row );
			}
		}
		return $out;
	}

	private static function strip_module_translatable_content( array $module ): array {
		$mod_name = $module['mod_name'] ?? '';
		if ( isset( $module['mod_settings'] ) && is_array( $module['mod_settings'] ) && $mod_name !== '' ) {
			$module['mod_settings'] = self::strip_mod_settings_translatable_content( $module, $mod_name );
		}
		if ( ! empty( $module['cols'] ) && is_array( $module['cols'] ) ) {
			foreach ( $module['cols'] as $index => $col ) {
				$module['cols'][ $index ] = self::strip_translatable_content_from_builder_col( $col );
			}
		}
		return $module;
	}

	private static function strip_mod_settings_translatable_content( array $module, string $mod_name ): array {
		$out       = $module['mod_settings'];
		$protected = self::get_protected_translatable_field_ids( $module, $mod_name );
		if ( empty( $protected ) ) {
			return $out;
		}

		foreach ( array_keys( $protected ) as $field_id ) {
			if ( str_contains( $field_id, '::' ) ) {
				list( $rep_key, $idx, $sub_key ) = explode( '::', $field_id, 3 );
				if ( $rep_key === 'search_filter_fields' && $sub_key === 'val.label' && isset( $out[ $rep_key ][ $idx ]['val']['label'] ) ) {
					$out[ $rep_key ][ $idx ]['val']['label'] = '';
				} elseif ( isset( $out[ $rep_key ][ $idx ][ $sub_key ] ) ) {
					$out[ $rep_key ][ $idx ][ $sub_key ] = '';
				}
				continue;
			}

			if ( preg_match( '/^(title_accordion|text_accordion|title_tab|text_tab)-(\d+)$/', $field_id, $matches ) ) {
				$sub_key  = $matches[1];
				$index    = (int) $matches[2];
				$rep_key  = str_contains( $sub_key, 'accordion' ) ? 'content_accordion' : 'tab_content_tab';
				if ( isset( $out[ $rep_key ][ $index ][ $sub_key ] ) ) {
					$out[ $rep_key ][ $index ][ $sub_key ] = '';
				}
				continue;
			}

			if ( array_key_exists( $field_id, $out ) ) {
				$out[ $field_id ] = is_array( $out[ $field_id ] ) ? [] : '';
			}
		}

		if ( ! empty( $out['builder_content'] ) && is_array( $out['builder_content'] ) ) {
			$out['builder_content'] = self::strip_translatable_content_from_builder_rows( $out['builder_content'] );
		}

		if ( $mod_name === 'accordion' && ! empty( $out['content_accordion'] ) && is_array( $out['content_accordion'] ) ) {
			foreach ( $out['content_accordion'] as $index => $item ) {
				if ( ! empty( $item['builder_content'] ) && is_array( $item['builder_content'] ) ) {
					$out['content_accordion'][ $index ]['builder_content'] = self::strip_translatable_content_from_builder_rows( $item['builder_content'] );
				}
			}
		}

		if ( $mod_name === 'tab' && ! empty( $out['tab_content_tab'] ) && is_array( $out['tab_content_tab'] ) ) {
			foreach ( $out['tab_content_tab'] as $index => $item ) {
				if ( ! empty( $item['builder_content'] ) && is_array( $item['builder_content'] ) ) {
					$out['tab_content_tab'][ $index ]['builder_content'] = self::strip_translatable_content_from_builder_rows( $item['builder_content'] );
				}
			}
		}

		if ( $mod_name === 'toggle' ) {
			foreach ( [ 'toggle1', 'toggle2' ] as $toggle_key ) {
				if ( ! empty( $out[ $toggle_key ] ) && is_array( $out[ $toggle_key ] ) ) {
					$out[ $toggle_key ] = self::strip_translatable_content_from_builder_rows( $out[ $toggle_key ] );
				}
			}
		}

		foreach ( [ '_tooltip', '_link' ] as $shared_key ) {
			if ( array_key_exists( $shared_key, $out ) ) {
				$out[ $shared_key ] = '';
			}
		}

		return $out;
	}

	private static function strip_shared_styling_text( array $styling ): array {
		$out = $styling;
		foreach ( [ '_tooltip', '_link' ] as $key ) {
			if ( array_key_exists( $key, $out ) ) {
				$out[ $key ] = '';
			}
		}
		return $out;
	}

	private static function merge_component_styling_for_wpml( array $src_styling, array $tgt_styling ): array {
		$out = $src_styling;
		foreach ( [ '_tooltip', '_link' ] as $k ) {
			if ( array_key_exists( $k, $tgt_styling ) ) {
				$out[ $k ] = $tgt_styling[ $k ];
			}
		}
		return $out;
	}

	/* English layout/structure with translated text from the target post (same path as translate_module). */
	private static function merge_wpml_module_settings( array $src_module, array $tgt_module ): array {
		$src_ms = isset( $src_module['mod_settings'] ) && is_array( $src_module['mod_settings'] ) ? $src_module['mod_settings'] : [];
		$tgt_ms = isset( $tgt_module['mod_settings'] ) && is_array( $tgt_module['mod_settings'] ) ? $tgt_module['mod_settings'] : [];

		if ( empty( $src_ms ) ) {
			return $tgt_ms;
		}
		if ( empty( $tgt_ms ) ) {
			return $src_ms;
		}

		$mod_name      = isset( $src_module['mod_name'] ) ? $src_module['mod_name'] : '';
		$module_class  = $mod_name !== '' ? self::get_module( $mod_name ) : null;
		$merged_module = $src_module;
		$merged_module['mod_settings'] = $src_ms;

		if ( $module_class && method_exists( $module_class, 'get_translatable_fields' ) && method_exists( $module_class, 'translate_module' ) ) {
			$translatable  = $module_class::get_translatable_fields( $tgt_module, $module_class );
			$translations  = [];
			foreach ( $translatable as $field ) {
				if ( ! empty( $field['id'] ) && array_key_exists( 'value', $field ) ) {
					$translations[ $field['id'] ] = $field['value'];
				}
			}
			if ( ! empty( $translations ) ) {
				$merged_module = self::prepare_module_for_wpml_translate( $merged_module );
				$merged_module = $module_class::translate_module( $merged_module, $translations );
			}
		}

		$merged = isset( $merged_module['mod_settings'] ) && is_array( $merged_module['mod_settings'] ) ? $merged_module['mod_settings'] : $src_ms;
		$merged = self::merge_nested_module_builder_rows( $merged, $src_ms, $tgt_ms, $mod_name );

		foreach ( [ '_tooltip', '_link' ] as $shared_k ) {
			if ( array_key_exists( $shared_k, $tgt_ms ) ) {
				$merged[ $shared_k ] = $tgt_ms[ $shared_k ];
			}
		}

		return $merged;
	}

	/**
	 * Decode JSON-backed mod_settings before translate_module runs during layout sync.
	 */
	private static function prepare_module_for_wpml_translate( array $module ): array {
		$mod_name = $module['mod_name'] ?? '';
		$ms       = $module['mod_settings'] ?? [];
		if ( $mod_name === 'contact' && ! empty( $ms['field_extra'] ) && is_string( $ms['field_extra'] ) ) {
			$decoded = json_decode( $ms['field_extra'], true );
			if ( is_array( $decoded ) ) {
				$module['mod_settings']['field_extra'] = $decoded;
			}
		}
		return $module;
	}

	private static function group_string_translation_by_elementid( $string_translations, $lang ) {
		$result = [];
		if ( ! empty( $string_translations ) ) {
			foreach ( $string_translations as $key => $value ) {
				if ( isset( $value[ $lang ]['value'] ) ) { /* just being cautios */
					list( $post_id, $element_id, $option_id ) = explode( '/', $key );
					$result[ $element_id ][ $option_id ] = $value[ $lang ]['value'];
				}
			}
		}

		return $result;
	}

	public static function recursive_translate_fields( $row ) {
		if ( ! empty( $row['styling'] ) ) {
			$row['styling'] = self::translate_shared_fields( $row['styling'], $row['element_id'] );
		}

		if ( ! empty( $row['cols'] ) ) {
			foreach ( $row['cols'] as &$col ) {
				if ( ! empty( $col['styling'] ) ) {
					$col['styling'] = self::translate_shared_fields( $col['styling'], $col['element_id'] );
				}

				if ( ! empty( $col['modules'] ) ) {
					foreach ( $col['modules'] as &$mod ) {
						if ( isset( $mod['mod_name'], $mod['element_id'], $mod['mod_settings'] )
							/* modules with nested Builder content are always sent for translation */
							&& ( isset( self::$translations[ $mod['element_id'] ] ) || in_array( $mod['mod_name'], [ 'tab', 'accordion', 'toggle' ], true ) )
						) {
							$module = self::get_module( $mod['mod_name'] );
							if ( $module ) {
								$mod = $module::translate_module( $mod, self::$translations[ $mod['element_id'] ] ?? [] );
								$mod['mod_settings'] = self::translate_shared_fields( $mod['mod_settings'], $mod['element_id'] );
							}
						}
						self::translate_nested_module_builder_rows( $mod );
						$mod = self::recursive_translate_fields( $mod ); // for subrows
					}
				}
			}
		}

		return $row;
	}

	public static function recursive_register_row_translatable_fields( $row ) {
		if ( ! empty( $row['styling'] ) ) {
			self::register_translatable_shared_fields( $row['styling'], $row['element_id'] );
		}
		if ( ! empty( $row['cols'] ) ) {
			foreach ( $row['cols'] as $col ) {
				if ( ! empty( $col['styling'] ) ) {
					self::register_translatable_shared_fields( $col['styling'], $col['element_id'] );
				}

				if ( ! empty( $col['modules'] ) ) {
					foreach ( $col['modules'] as $mod ) {
						if ( isset( $mod['mod_name'] ) ) {
							$module = self::get_module( $mod['mod_name'] );
							if ( $module ) {
								$translatable_fields = $module::get_translatable_fields( $mod, $module );
								self::register( $translatable_fields, $mod['element_id'] );
								if ( ! empty( $mod['mod_settings'] ) ) {
									self::register_translatable_shared_fields( $mod['mod_settings'], $mod['element_id'] );
								}
							}
						}
						self::register_nested_module_builder_rows( $mod );
						self::recursive_register_row_translatable_fields( $mod ); // for subrows
					}
				}
			}
		}
	}

	/**
	 * Register fields that exist in all components and can be translated
	 */
	private static function register_translatable_shared_fields( $component, $component_id ) {
		$fields = [];
		if ( isset( $component['_tooltip'] ) ) {
			$fields[] = [
				'value' => $component['_tooltip'],
				'id' => '_tooltip'
			];
		}
		if ( isset( $component['_link'] ) ) {
			$fields[] = [
				'value' => $component['_link'],
				'id' => '_link'
			];
		}

		if ( ! empty( $fields ) ) {
			self::register( $fields, $component_id );
		}
	}

	/**
	 * Translate shared fields that exist in all components
	 */
	private static function translate_shared_fields( $component, $component_id ) {
		if ( isset( self::$translations[ $component_id ]['_tooltip'] ) ) {
			$component['_tooltip'] = self::$translations[ $component_id ]['_tooltip'];
		}
		if ( isset( self::$translations[ $component_id ]['_link'] ) ) {
			$component['_link'] = self::$translations[ $component_id ]['_link'];
		}

		return $component;
	}

	/**
	 * Apply WPML string translations onto the translation post Builder data (keeps translation element_ids).
	 */
	private static function apply_wpml_translations_to_target_builder_data( array $source, array $target ): array {
		return self::reconcile_wpml_component_collection( $source, $target, 'apply_wpml_translations_to_row', 'recursive_translate_fields', true );
	}

	private static function apply_wpml_translations_to_row( array $src_row, array $tgt_row ): array {
		$out     = $tgt_row;
		$src_eid = $src_row['element_id'] ?? '';
		if ( $src_eid !== '' && ! empty( $out['styling'] ) && is_array( $out['styling'] ) ) {
			$out['styling'] = self::translate_shared_fields( $out['styling'], $src_eid );
		}
		if ( ! empty( $src_row['cols'] ) && is_array( $src_row['cols'] ) ) {
			$out['cols'] = self::apply_wpml_translations_to_cols( $src_row['cols'], isset( $out['cols'] ) && is_array( $out['cols'] ) ? $out['cols'] : [] );
		}
		return $out;
	}

	private static function apply_wpml_translations_to_cols( array $src_cols, array $tgt_cols ): array {
		return self::reconcile_wpml_component_collection( $src_cols, $tgt_cols, 'apply_wpml_translations_to_col', 'recursive_translate_fields', true );
	}

	private static function apply_wpml_translations_to_col( array $src_col, array $tgt_col ): array {
		$out     = $tgt_col;
		$src_eid = $src_col['element_id'] ?? '';
		if ( $src_eid !== '' && ! empty( $out['styling'] ) && is_array( $out['styling'] ) ) {
			$out['styling'] = self::translate_shared_fields( $out['styling'], $src_eid );
		}
		if ( ! empty( $src_col['modules'] ) && is_array( $src_col['modules'] ) ) {
			$out['modules'] = self::apply_wpml_translations_to_modules( $src_col['modules'], isset( $out['modules'] ) && is_array( $out['modules'] ) ? $out['modules'] : [] );
		}
		return $out;
	}

	private static function apply_wpml_translations_to_modules( array $src_mods, array $tgt_mods ): array {
		return self::reconcile_wpml_component_collection( $src_mods, $tgt_mods, 'apply_wpml_translations_to_module', 'recursive_translate_fields', true );
	}

	private static function apply_wpml_translations_to_module( array $src_mod, array $tgt_mod ): array {
		$out          = $tgt_mod;
		$src_eid      = $src_mod['element_id'] ?? '';
		$mod_name     = $out['mod_name'] ?? '';
		$translations = ( $src_eid !== '' && isset( self::$translations[ $src_eid ] ) ) ? self::$translations[ $src_eid ] : [];

		if ( isset( $src_mod['mod_settings'], $out['mod_settings'] ) && is_array( $src_mod['mod_settings'] ) && is_array( $out['mod_settings'] ) ) {
			$out['mod_settings'] = self::sync_search_filter_settings( $src_mod['mod_settings'], $out['mod_settings'] );
		}

		if ( $mod_name !== '' && ( ! empty( $translations ) || in_array( $mod_name, [ 'tab', 'accordion', 'toggle' ], true ) ) ) {
			$module = self::get_module( $mod_name );
			if ( $module ) {
				if ( ! empty( $translations ) ) {
					$out = $module::translate_module( $out, $translations );
				}
				if ( ! empty( $out['mod_settings'] ) && is_array( $out['mod_settings'] ) && $src_eid !== '' ) {
					$out['mod_settings'] = self::translate_shared_fields( $out['mod_settings'], $src_eid );
				}
			}
		}

		$out = self::apply_wpml_translations_to_nested_module_settings( $src_mod, $out );

		if ( ! empty( $src_mod['cols'] ) && is_array( $src_mod['cols'] ) ) {
			$out['cols'] = self::apply_wpml_translations_to_cols( $src_mod['cols'], isset( $out['cols'] ) && is_array( $out['cols'] ) ? $out['cols'] : [] );
		}

		return $out;
	}

	private static function apply_wpml_translations_to_nested_module_settings( array $src_mod, array $tgt_mod ): array {
		$src_ms = isset( $src_mod['mod_settings'] ) && is_array( $src_mod['mod_settings'] ) ? $src_mod['mod_settings'] : [];
		$tgt_ms = isset( $tgt_mod['mod_settings'] ) && is_array( $tgt_mod['mod_settings'] ) ? $tgt_mod['mod_settings'] : [];
		if ( empty( $src_ms ) ) {
			return $tgt_mod;
		}

		$mod_name  = $src_mod['mod_name'] ?? '';
		$merged_ms = $tgt_ms;

		if ( ! empty( $src_ms['builder_content'] ) && is_array( $src_ms['builder_content'] ) ) {
			$merged_ms['builder_content'] = self::apply_wpml_translations_to_target_builder_data(
				$src_ms['builder_content'],
				isset( $tgt_ms['builder_content'] ) && is_array( $tgt_ms['builder_content'] ) ? $tgt_ms['builder_content'] : []
			);
		}

		if ( $mod_name === 'accordion' && ! empty( $src_ms['content_accordion'] ) && is_array( $src_ms['content_accordion'] ) ) {
			$merged_ms['content_accordion'] = self::apply_wpml_translations_to_repeater_panels(
				$src_ms['content_accordion'],
				isset( $tgt_ms['content_accordion'] ) && is_array( $tgt_ms['content_accordion'] ) ? $tgt_ms['content_accordion'] : []
			);
		}

		if ( $mod_name === 'tab' && ! empty( $src_ms['tab_content_tab'] ) && is_array( $src_ms['tab_content_tab'] ) ) {
			$merged_ms['tab_content_tab'] = self::apply_wpml_translations_to_repeater_panels(
				$src_ms['tab_content_tab'],
				isset( $tgt_ms['tab_content_tab'] ) && is_array( $tgt_ms['tab_content_tab'] ) ? $tgt_ms['tab_content_tab'] : []
			);
		}

		if ( $mod_name === 'toggle' ) {
			foreach ( [ 'toggle1', 'toggle2' ] as $toggle_key ) {
				if ( ! empty( $src_ms[ $toggle_key ] ) && is_array( $src_ms[ $toggle_key ] ) ) {
					$merged_ms[ $toggle_key ] = self::apply_wpml_translations_to_target_builder_data(
						$src_ms[ $toggle_key ],
						isset( $tgt_ms[ $toggle_key ] ) && is_array( $tgt_ms[ $toggle_key ] ) ? $tgt_ms[ $toggle_key ] : []
					);
				}
			}
		}

		$tgt_mod['mod_settings'] = $merged_ms;
		return $tgt_mod;
	}

	private static function apply_wpml_translations_to_repeater_panels( array $src_items, array $tgt_items ): array {
		$out = $tgt_items;
		foreach ( $src_items as $index => $src_item ) {
			if ( ! isset( $out[ $index ] ) || ! is_array( $out[ $index ] ) ) {
				continue;
			}
			if ( ! empty( $src_item['builder_content'] ) && is_array( $src_item['builder_content'] ) ) {
				$out[ $index ]['builder_content'] = self::apply_wpml_translations_to_target_builder_data(
					$src_item['builder_content'],
					isset( $out[ $index ]['builder_content'] ) && is_array( $out[ $index ]['builder_content'] ) ? $out[ $index ]['builder_content'] : []
				);
			}
		}
		return $out;
	}

	/**
	 * Register strings for nested rows inside accordion/tab panels, toggle states, layout parts, etc.
	 */
	private static function register_nested_module_builder_rows( array $mod ) : void {
		if ( empty( $mod['mod_settings'] ) || ! is_array( $mod['mod_settings'] ) ) {
			return;
		}
		foreach ( self::collect_nested_builder_rows( $mod['mod_name'] ?? '', $mod['mod_settings'] ) as $subrow ) {
			self::recursive_register_row_translatable_fields( $subrow );
		}
	}

	/**
	 * Apply WPML string translations to nested builder rows.
	 */
	private static function translate_nested_module_builder_rows( array &$mod ) : void {
		if ( empty( $mod['mod_settings'] ) || ! is_array( $mod['mod_settings'] ) ) {
			return;
		}
		$mod_name = $mod['mod_name'] ?? '';
		$ms       = &$mod['mod_settings'];

		if ( ! empty( $ms['builder_content'] ) && is_array( $ms['builder_content'] ) ) {
			foreach ( $ms['builder_content'] as &$subrow ) {
				if ( is_array( $subrow ) ) {
					$subrow = self::recursive_translate_fields( $subrow );
				}
			}
			unset( $subrow );
		}

		if ( $mod_name === 'accordion' && ! empty( $ms['content_accordion'] ) && is_array( $ms['content_accordion'] ) ) {
			foreach ( $ms['content_accordion'] as &$item ) {
				if ( ! empty( $item['builder_content'] ) && is_array( $item['builder_content'] ) ) {
					foreach ( $item['builder_content'] as &$subrow ) {
						if ( is_array( $subrow ) ) {
							$subrow = self::recursive_translate_fields( $subrow );
						}
					}
					unset( $subrow );
				}
			}
			unset( $item );
		}

		if ( $mod_name === 'tab' && ! empty( $ms['tab_content_tab'] ) && is_array( $ms['tab_content_tab'] ) ) {
			foreach ( $ms['tab_content_tab'] as &$item ) {
				if ( ! empty( $item['builder_content'] ) && is_array( $item['builder_content'] ) ) {
					foreach ( $item['builder_content'] as &$subrow ) {
						if ( is_array( $subrow ) ) {
							$subrow = self::recursive_translate_fields( $subrow );
						}
					}
					unset( $subrow );
				}
			}
			unset( $item );
		}

		if ( $mod_name === 'toggle' ) {
			foreach ( [ 'toggle1', 'toggle2' ] as $toggle_key ) {
				if ( ! empty( $ms[ $toggle_key ] ) && is_array( $ms[ $toggle_key ] ) ) {
					foreach ( $ms[ $toggle_key ] as &$subrow ) {
						if ( is_array( $subrow ) ) {
							$subrow = self::recursive_translate_fields( $subrow );
						}
					}
					unset( $subrow );
				}
			}
		}
	}

	/**
	 * Merge nested builder rows when syncing layout from the default language post.
	 */
	private static function merge_nested_module_builder_rows( array $merged, array $src_ms, array $tgt_ms, string $mod_name ) : array {
		if ( ! empty( $src_ms['builder_content'] ) && is_array( $src_ms['builder_content'] ) ) {
			$merged['builder_content'] = self::merge_source_into_translation_builder_data(
				$src_ms['builder_content'],
				isset( $tgt_ms['builder_content'] ) && is_array( $tgt_ms['builder_content'] ) ? $tgt_ms['builder_content'] : []
			);
		}

		if ( $mod_name === 'accordion' && ! empty( $src_ms['content_accordion'] ) && is_array( $src_ms['content_accordion'] ) ) {
			$merged['content_accordion'] = self::merge_repeater_panel_builder_content(
				$src_ms['content_accordion'],
				isset( $tgt_ms['content_accordion'] ) && is_array( $tgt_ms['content_accordion'] ) ? $tgt_ms['content_accordion'] : [],
				'builder_content',
				[ 'title_accordion', 'text_accordion' ]
			);
		}

		if ( $mod_name === 'tab' && ! empty( $src_ms['tab_content_tab'] ) && is_array( $src_ms['tab_content_tab'] ) ) {
			$merged['tab_content_tab'] = self::merge_repeater_panel_builder_content(
				$src_ms['tab_content_tab'],
				isset( $tgt_ms['tab_content_tab'] ) && is_array( $tgt_ms['tab_content_tab'] ) ? $tgt_ms['tab_content_tab'] : [],
				'builder_content',
				[ 'title_tab', 'text_tab' ]
			);
		}

		if ( $mod_name === 'toggle' ) {
			foreach ( [ 'toggle1', 'toggle2' ] as $toggle_key ) {
				if ( ! empty( $src_ms[ $toggle_key ] ) && is_array( $src_ms[ $toggle_key ] ) ) {
					$merged[ $toggle_key ] = self::merge_source_into_translation_builder_data(
						$src_ms[ $toggle_key ],
						isset( $tgt_ms[ $toggle_key ] ) && is_array( $tgt_ms[ $toggle_key ] ) ? $tgt_ms[ $toggle_key ] : []
					);
				}
			}
			foreach ( [ 'on', 'off' ] as $label_key ) {
				if ( array_key_exists( $label_key, $tgt_ms ) ) {
					$merged[ $label_key ] = $tgt_ms[ $label_key ];
				}
			}
		}

		return $merged;
	}

	private static function merge_repeater_panel_builder_content( array $src_items, array $tgt_items, string $content_key, array $text_keys ) : array {
		$out = $tgt_items;
		foreach ( $src_items as $index => $src_item ) {
			$merged_item = $src_item;
			$tgt_item    = isset( $tgt_items[ $index ] ) && is_array( $tgt_items[ $index ] ) ? $tgt_items[ $index ] : [];
			if ( ! empty( $src_item[ $content_key ] ) && is_array( $src_item[ $content_key ] ) ) {
				$tgt_content = isset( $tgt_item[ $content_key ] ) && is_array( $tgt_item[ $content_key ] ) ? $tgt_item[ $content_key ] : [];
				$merged_item[ $content_key ] = self::merge_source_into_translation_builder_data( $src_item[ $content_key ], $tgt_content );
			}
			foreach ( $text_keys as $text_key ) {
				if ( isset( $tgt_item[ $text_key ] ) ) {
					$merged_item[ $text_key ] = $tgt_item[ $text_key ];
				}
			}
			$out[ $index ] = $merged_item;
		}
		return $out;
	}

	/**
	 * @return array<int, array>
	 */
	private static function collect_nested_builder_rows( string $mod_name, array $mod_settings ) : array {
		$rows = [];
		if ( ! empty( $mod_settings['builder_content'] ) && is_array( $mod_settings['builder_content'] ) ) {
			foreach ( $mod_settings['builder_content'] as $subrow ) {
				if ( is_array( $subrow ) ) {
					$rows[] = $subrow;
				}
			}
		}
		if ( $mod_name === 'accordion' && ! empty( $mod_settings['content_accordion'] ) && is_array( $mod_settings['content_accordion'] ) ) {
			foreach ( $mod_settings['content_accordion'] as $item ) {
				if ( ! empty( $item['builder_content'] ) && is_array( $item['builder_content'] ) ) {
					foreach ( $item['builder_content'] as $subrow ) {
						if ( is_array( $subrow ) ) {
							$rows[] = $subrow;
						}
					}
				}
			}
		}
		if ( $mod_name === 'tab' && ! empty( $mod_settings['tab_content_tab'] ) && is_array( $mod_settings['tab_content_tab'] ) ) {
			foreach ( $mod_settings['tab_content_tab'] as $item ) {
				if ( ! empty( $item['builder_content'] ) && is_array( $item['builder_content'] ) ) {
					foreach ( $item['builder_content'] as $subrow ) {
						if ( is_array( $subrow ) ) {
							$rows[] = $subrow;
						}
					}
				}
			}
		}
		if ( $mod_name === 'toggle' ) {
			foreach ( [ 'toggle1', 'toggle2' ] as $toggle_key ) {
				if ( ! empty( $mod_settings[ $toggle_key ] ) && is_array( $mod_settings[ $toggle_key ] ) ) {
					foreach ( $mod_settings[ $toggle_key ] as $subrow ) {
						if ( is_array( $subrow ) ) {
							$rows[] = $subrow;
						}
					}
				}
			}
		}
		return apply_filters( 'themify_builder_wpml_nested_builder_rows', $rows, $mod_name, $mod_settings );
	}

	public static function get_module( $name ) {
		$m = Themify_Builder_Component_Module::load_modules( $name );
		// WPML can deliver translations before Builder Pro registers its modules.
		// Only resolve modules from the installed, active Pro plugin, and only for
		// WPML calls. Do not load Pro or change normal site module availability.
		if ( ! $m && defined( 'ICL_SITEPRESS_VERSION' ) && defined( 'TBP_DIR' )
			&& class_exists( 'Themify_Builder_Model', false ) && is_string( $name )
			&& preg_match( '/^[a-z0-9-]+$/D', $name ) ) {
			$path = TBP_DIR . 'modules/module-' . $name . '.php';
			if ( is_file( $path ) ) {
				Themify_Builder_Model::add_module( $path );
				$m = Themify_Builder_Component_Module::load_modules( $name, true );
			}
		}
		if ( is_object( $m ) ) {
			return get_class( $m );
		} else if ( is_string( $m ) ) {
			return $m;
		}
	}

	private static function register( $translatable_fields, $element_id ) {
		if ( ! empty( $translatable_fields ) ) {
			foreach ( $translatable_fields as $field ) {
				if ( self::is_search_filter_setting( $field['id'] ) && ! self::is_search_filter_text( $field['id'] ) ) {
					continue;
				}
				do_action(
					'wpml_register_string',
					$field['value'],
					self::$package_data['post_id'] . '/' . $element_id . '/' . $field['id'],
					self::$package_data,
					isset( $field['title'] ) ? $field['title'] : '',
					isset( $field['type'] ) ? $field['type'] : 'LINE'
				);
			}
		}
	}
}