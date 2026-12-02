<?php
/**
 * Metadata for a newly created inquiry.
 *
 * @package MetalDivider\Inquiry
 */

declare( strict_types = 1 );

namespace MetalDivider\Inquiry\Fields;

/**
 * Writes the complete form or chat record alongside its ACF field references.
 */
final class InquiryMeta {

	/**
	 * Inserts a new inquiry's metadata as a single statement.
	 *
	 * @param int                  $post_id The new inquiry.
	 * @param array<string, mixed> $fields  The values to store.
	 * @param array<string,string> $keys    ACF references by field name.
	 */
	public static function insert( int $post_id, array $fields, array $keys ): bool {
		foreach ( $keys as $name => $field_key ) {
			if ( \array_key_exists( $name, $fields ) ) {
				$fields[ '_' . $name ] = $field_key;
			}
		}
		global $wpdb;
		if ( ! \is_object( $wpdb ) || empty( $wpdb->postmeta ) || ! \method_exists( $wpdb, 'prepare' ) || ! \method_exists( $wpdb, 'query' ) ) {
			foreach ( $fields as $name => $value ) {
				\update_post_meta( $post_id, $name, $value );
			}
			return true;
		}
		$args = array( $wpdb->postmeta );
		foreach ( $fields as $name => $value ) {
			$args[] = $post_id;
			$args[] = $name;
			$args[] = (string) \maybe_serialize( $value );
		}
		$values = \implode( ', ', \array_fill( 0, \count( $fields ), '(%d, %s, %s)' ) );
		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- the generated tuples contain only placeholders; identifier and every value are bound.
		$sql = $wpdb->prepare( "INSERT INTO %i (post_id, meta_key, meta_value) VALUES {$values}", ...$args );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.NotPrepared -- the complete prepared insert precedes metadata cache invalidation.
		if ( ! \is_string( $sql ) || \count( $fields ) !== $wpdb->query( $sql ) ) {
			return false;
		}
		\wp_cache_delete( $post_id, 'post_meta' );
		return true;
	}
}
