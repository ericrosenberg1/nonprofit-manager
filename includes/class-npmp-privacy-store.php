<?php
/**
 * NPMP_Privacy_Store: every database read and write the personal data tools
 * make (includes/npmp-privacy.php). Tests hand npmp_privacy_store() their own
 * store with the same methods.
 *
 * @package NonprofitManager
 */

defined( 'ABSPATH' ) || exit;

require_once __DIR__ . '/npmp-mb-compat.php';

/**
 * Database access for the privacy tools, on WordPress.
 */
class NPMP_Privacy_Store {

	/**
	 * Open erase requests read a page at a time in open_erase_emails().
	 *
	 * @var int
	 */
	const OPEN_REQUESTS_PAGE = 500;

	/**
	 * Contact meta a kept unsubscribed contact keeps. _npmp_free_import is a
	 * yes or no mark that keeps the free import total right while the
	 * contact exists, and names nobody. _npmp_privacy_erased records when we
	 * cut the record down.
	 *
	 * @var string[]
	 */
	const KEEP_META = array( 'npmp_email', 'npmp_status', '_npmp_free_import', '_npmp_privacy_erased' );

	/**
	 * The tables from before contacts and gifts became posts, with the
	 * columns the export may show. Every column any version created, less
	 * each row's own ID and the old signup token.
	 *
	 * @var array<string,string[]>
	 */
	const LEGACY_COLUMNS = array(
		'npmp_members'   => array( 'name', 'email', 'membership_level', 'status', 'phone', 'mobile', 'address_line1', 'address_line2', 'city', 'state', 'postal_code', 'country', 'tags', 'source', 'last_contacted', 'last_donation_at', 'donation_count', 'donation_total', 'notes', 'created_at', 'updated_at' ),
		'npmp_contacts'  => array( 'email', 'name', 'status', 'created_at', 'updated_at' ),
		'npmp_donations' => array( 'name', 'email', 'amount', 'frequency', 'gateway', 'created_at' ),
	);

	/**
	 * Positive integer IDs, in order, with no blanks.
	 *
	 * @param array $ids IDs.
	 * @return int[]
	 */
	private static function int_ids( array $ids ) {
		return array_values( array_filter( array_map( 'intval', $ids ) ) );
	}

	/**
	 * A prepared match of a column against the address in any letter case,
	 * with every other letter exact. MySQL's LOWER() lowercases accented
	 * capitals on both sides (JOSÉ finds josé). We compare the lowercase
	 * bytes with HEX(), because a plain = goes through the column's
	 * collation, and utf8mb4_unicode_520_ci reads é and e as one letter, so
	 * josé@ would match jose@, a different mailbox.
	 *
	 * We TRIM() the stored value, as the PHP compares trim(), so a row
	 * written straight to the database with a space at either end still
	 * matches (review 4, F1). Every writer in both plugins stores the
	 * address through sanitize_email(), which drops spaces.
	 *
	 * @param string $column Column, as written in the SQL.
	 * @param string $email  Address.
	 * @param string $table  Prefix-less table that holds the column, so a
	 *                       column in another charset (latin1) converts first.
	 * @return string
	 */
	private static function match_email( $column, $email, $table = '' ) {
		global $wpdb;
		$email = trim( (string) $email );
		$sides = self::email_sql( $column, $table );
		return $wpdb->prepare( "{$sides[0]} = {$sides[1]}", $email ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare -- Fixed column name from our own code, and one %s inside $sides[1].
	}

	/**
	 * The two sides of an email match: the stored value as lowercase hex,
	 * and the same for one %s placeholder.
	 *
	 * On a latin1 column, é is one byte (E9), so we convert both sides to
	 * utf8mb4 before LOWER() and HEX(). We convert only there, so a utf8mb4
	 * site, and SQLite, run the plain SQL. A binary column has no charset
	 * (get_col_charset() answers false), so it stays on the plain SQL and
	 * matches its bytes exactly, as before.
	 *
	 * @param string $column Column, as written in the SQL.
	 * @param string $table  Prefix-less table, or '' to skip the charset check.
	 * @return array{0:string,1:string}
	 */
	private static function email_sql( $column, $table ) {
		if ( self::column_needs_convert( $table, $column ) ) {
			return array( "HEX( LOWER( CONVERT( TRIM( {$column} ) USING utf8mb4 ) ) )", 'HEX( LOWER( CONVERT( %s USING utf8mb4 ) ) )' );
		}
		return array( "HEX( LOWER( TRIM( {$column} ) ) )", 'HEX( LOWER( %s ) )' );
	}

	/**
	 * Whether a column stores text in a charset other than utf8, so an
	 * accented letter's bytes differ from the address we're given.
	 *
	 * @param string $table  Prefix-less table.
	 * @param string $column Column, with or without a table alias.
	 * @return bool
	 */
	private static function column_needs_convert( $table, $column ) {
		global $wpdb;
		if ( '' === (string) $table || ! is_object( $wpdb ) || ! method_exists( $wpdb, 'get_col_charset' ) ) {
			return false;
		}
		$bare    = (string) preg_replace( '/^.*\./', '', (string) $column );
		$charset = $wpdb->get_col_charset( $wpdb->prefix . $table, $bare );
		if ( ! is_string( $charset ) || '' === $charset ) {
			return false;
		}
		return ! in_array( strtolower( $charset ), array( 'utf8mb4', 'utf8', 'utf8mb3' ), true );
	}

	/**
	 * Tables that exist, asked once a request.
	 *
	 * @var array<string,bool>
	 */
	private $tables = array();

	/**
	 * Whether a table with this prefix-less name exists.
	 *
	 * @param string $name Table name without the prefix.
	 * @return bool
	 */
	public function has_table( $name ) {
		global $wpdb;
		if ( ! isset( $this->tables[ $name ] ) ) {
			$table = $wpdb->prefix . $name;
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
			$this->tables[ $name ] = ( $table === $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $table ) ) ) );
		}
		return $this->tables[ $name ];
	}

	/**
	 * Every contact with this address, in any post status, oldest first.
	 *
	 * The npmp_email meta has no index of its own, so this reads every npmp_email row
	 * once. That's one query per request, never one per contact.
	 *
	 * @param string $email Email address.
	 * @return array<int,array{id:int,status:string,post_status:string}>
	 */
	public function contacts( $email ) {
		global $wpdb;
		$match = self::match_email( 'e.meta_value', $email, 'postmeta' );
		// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- $match comes from match_email(), which runs $wpdb->prepare().
		$rows = $wpdb->get_results(
			"SELECT p.ID AS id, p.post_status AS post_status, COALESCE( s.meta_value, '' ) AS status
			 FROM {$wpdb->postmeta} e
			 INNER JOIN {$wpdb->posts} p ON p.ID = e.post_id
			 LEFT JOIN {$wpdb->postmeta} s ON s.post_id = p.ID AND s.meta_key = 'npmp_status'
			 WHERE e.meta_key = 'npmp_email' AND p.post_type = 'npmp_contact' AND {$match}
			 ORDER BY p.ID ASC",
			ARRAY_A
		);
		// phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$out = array();
		$ids = array();
		foreach ( (array) $rows as $row ) {
			$id = (int) $row['id'];
			if ( isset( $ids[ $id ] ) ) {
				continue;
			}
			$ids[ $id ] = true;
			$out[]      = array(
				'id'          => $id,
				'status'      => '' === (string) $row['status'] ? 'subscribed' : (string) $row['status'],
				'post_status' => (string) $row['post_status'],
			);
		}
		return $out;
	}

	/**
	 * Contact IDs for many addresses at once, with the same match as
	 * contacts(). The General Settings card asks for every open erase
	 * request, so one contacts() call per address cost a scan of every
	 * npmp_email row each (9.5 s for 1,000 requests and 20,000 contacts,
	 * review 4, F2). Here MySQL folds the addresses in one query and reads
	 * the npmp_email rows once, 500 addresses at a time.
	 *
	 * @param string[] $emails Addresses.
	 * @return array<string,int[]> Contact IDs, oldest first, by the trimmed address given.
	 */
	public function contact_ids_by_email( array $emails ) {
		global $wpdb;
		$want = array();
		foreach ( $emails as $email ) {
			$email = trim( (string) $email );
			if ( '' !== $email ) {
				$want[ $email ] = array();
			}
		}
		$sides = self::email_sql( 'e.meta_value', 'postmeta' );
		foreach ( array_chunk( array_keys( $want ), 500 ) as $chunk ) {
			// Each address as MySQL folds it, so PHP never guesses MySQL's LOWER().
			$fold = array();
			foreach ( array_keys( $chunk ) as $i ) {
				$fold[] = $sides[1] . ' AS k' . (int) $i;
			}
			$fold = implode( ', ', $fold );
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare -- $fold holds one fixed expression per %s, one per address.
			$keys = $wpdb->get_row( $wpdb->prepare( "SELECT {$fold}", $chunk ), ARRAY_N );
			if ( ! is_array( $keys ) ) {
				// The query failed: ask per address, so one bad address
				// costs only its own answer.
				$want = $this->contact_ids_one_by_one( $chunk, $want );
				continue;
			}
			$by = array();
			foreach ( $chunk as $i => $email ) {
				if ( isset( $keys[ $i ] ) && '' !== (string) $keys[ $i ] ) {
					$by[ (string) $keys[ $i ] ][] = $email;
				}
			}
			if ( ! $by ) {
				continue;
			}
			$in = implode( ', ', array_fill( 0, count( $by ), '%s' ) );
			// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare -- Fixed expression from email_sql(), and $in holds one %s per key.
			$rows = $wpdb->get_results(
				$wpdb->prepare(
					"SELECT p.ID AS id, {$sides[0]} AS k
					 FROM {$wpdb->postmeta} e
					 INNER JOIN {$wpdb->posts} p ON p.ID = e.post_id
					 WHERE e.meta_key = 'npmp_email' AND p.post_type = 'npmp_contact' AND {$sides[0]} IN ( {$in} )
					 ORDER BY p.ID ASC",
					array_map( 'strval', array_keys( $by ) )
				),
				ARRAY_A
			);
			// phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare
			if ( ! is_array( $rows ) ) {
				$want = $this->contact_ids_one_by_one( $chunk, $want );
				continue;
			}
			foreach ( $rows as $row ) {
				foreach ( $by[ (string) $row['k'] ] ?? array() as $email ) {
					$id = (int) $row['id'];
					if ( ! in_array( $id, $want[ $email ], true ) ) {
						$want[ $email ][] = $id;
					}
				}
			}
		}
		return $want;
	}

	/**
	 * Contact IDs through contacts(), one address at a time, for a batch
	 * whose query failed.
	 *
	 * @param string[]            $emails Trimmed addresses.
	 * @param array<string,int[]> $want   Answers so far.
	 * @return array<string,int[]>
	 */
	private function contact_ids_one_by_one( array $emails, array $want ) {
		foreach ( $emails as $email ) {
			$want[ $email ] = array_map( 'intval', wp_list_pluck( $this->contacts( $email ), 'id' ) );
		}
		return $want;
	}

	/**
	 * A contact's stored fields for the export.
	 *
	 * @param int $id Contact post ID.
	 * @return array{title:string,content:string,date:string,modified:string,meta:array<string,mixed>,former_emails:string[]}|null
	 */
	public function contact_record( $id ) {
		$post = get_post( (int) $id );
		if ( ! $post || 'npmp_contact' !== $post->post_type ) {
			return null;
		}
		$meta = array();
		foreach ( (array) get_post_meta( $post->ID ) as $key => $values ) {
			$meta[ $key ] = maybe_unserialize( is_array( $values ) ? reset( $values ) : $values );
		}
		return array(
			'title'         => (string) $post->post_title,
			'content'       => (string) $post->post_content,
			'date'          => (string) $post->post_date,
			'modified'      => (string) $post->post_modified,
			'meta'          => $meta,
			// One row per old address (npmp-email-change.php), and $meta holds one value a key.
			'former_emails' => (array) get_post_meta( $post->ID, '_npmp_former_email' ),
		);
	}

	/**
	 * Delete a contact for good. WordPress removes its meta and terms, and
	 * our own deleted_post listeners give its free import place back.
	 *
	 * @param int    $id    Contact post ID.
	 * @param string $email Address, for the caches.
	 * @return bool
	 */
	public function delete_contact( $id, $email ) {
		$done = (bool) wp_delete_post( (int) $id, true );
		$this->forget_contact( $id, $email );
		return $done;
	}

	/**
	 * Strip a contact down to its email and status.
	 *
	 * @param int    $id    Contact post ID.
	 * @param string $email The contact's stored address.
	 * @return bool Whether anything changed.
	 */
	public function strip_contact( $id, $email ) {
		$post = get_post( (int) $id );
		if ( ! $post ) {
			return false;
		}
		$changed = false;
		foreach ( array_keys( (array) get_post_meta( $post->ID ) ) as $key ) {
			if ( in_array( $key, self::KEEP_META, true ) ) {
				continue;
			}
			delete_post_meta( $post->ID, $key );
			$changed = true;
		}
		$stored = (string) get_post_meta( $post->ID, 'npmp_email', true );
		$want   = array(
			'post_title' => '' !== $stored ? $stored : $email,
			// WordPress made the slug from the old title, the name.
			'post_name'  => 'erased-' . (int) $post->ID,
		);
		if ( $this->post_needs_strip( $post, $want ) ) {
			// We keep the record's added and last-changed dates: we store no
			// unsubscribe date of its own, so the last change before the erase
			// is the nearest record of the person's choice.
			$keep_dates = static function ( $data ) use ( $post ) {
				$data['post_modified']     = $post->post_modified;
				$data['post_modified_gmt'] = $post->post_modified_gmt;
				return $data;
			};
			add_filter( 'wp_insert_post_data', $keep_dates, 99 );
			$this->strip_post( $post->ID, $want );
			remove_filter( 'wp_insert_post_data', $keep_dates, 99 );
			$changed = true;
		}
		if ( $this->sweep_post( $post->ID ) ) {
			$changed = true;
		}
		if ( $changed && '' === (string) get_post_meta( $post->ID, '_npmp_privacy_erased', true ) ) {
			update_post_meta( $post->ID, '_npmp_privacy_erased', gmdate( 'Y-m-d H:i:s' ) );
		}
		// Pro's groups, while Pro registers them. With Pro off or unlicensed,
		// Pro's eraser deletes the rows by taxonomy name, and
		// npmp_privacy_hold_reasons() holds if any are left.
		$taxonomies = get_object_taxonomies( 'npmp_contact' );
		if ( $taxonomies ) {
			$terms = wp_get_object_terms( $post->ID, $taxonomies, array( 'fields' => 'ids' ) );
			if ( ! is_wp_error( $terms ) && $terms ) {
				wp_delete_object_term_relationships( $post->ID, $taxonomies );
				$changed = true;
			}
		}
		$this->forget_contact( $id, $email );
		return $changed;
	}

	/**
	 * Clear what the member manager remembers about a contact.
	 *
	 * @param int    $id    Contact post ID.
	 * @param string $email Address.
	 * @return void
	 */
	private function forget_contact( $id, $email ) {
		wp_cache_delete( 'npmp_member_' . (int) $id, 'npmp_members' );
		// The member manager keys its cache with strtolower(). We also clear
		// the fully folded key in case a later version folds with mb.
		wp_cache_delete( 'npmp_member_email_' . strtolower( trim( (string) $email ) ), 'npmp_members' );
		wp_cache_delete( 'npmp_member_email_' . npmp_mb_lower( trim( (string) $email ) ), 'npmp_members' );
		wp_cache_delete( 'npmp_members_all', 'npmp_members' );
		if ( class_exists( 'NPMP_Member_Manager' ) ) {
			NPMP_Member_Manager::get_instance()->forget_email( (string) $email );
		}
	}

	/**
	 * Whether a post still carries text the strip clears.
	 *
	 * @param WP_Post $post Post.
	 * @param array   $want Title and slug it should have.
	 * @return bool
	 */
	private function post_needs_strip( $post, array $want ) {
		foreach ( $want as $field => $value ) {
			if ( (string) $post->$field !== (string) $value ) {
				return true;
			}
		}
		foreach ( array( 'post_content', 'post_excerpt', 'post_content_filtered', 'to_ping', 'pinged' ) as $field ) {
			if ( '' !== trim( (string) $post->$field ) ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * Write a stripped post: the title and slug given, and no content,
	 * excerpt, filtered content, or ping lists. Then drop the old slug
	 * WordPress saves on a slug change, and give the post a GUID with no
	 * slug in it.
	 *
	 * @param int   $id   Post ID.
	 * @param array $want Title and slug.
	 * @return void
	 */
	private function strip_post( $id, array $want ) {
		global $wpdb;
		$id = (int) $id;
		wp_update_post(
			array_merge(
				array(
					'ID'                    => $id,
					'post_content'          => '',
					'post_excerpt'          => '',
					'post_content_filtered' => '',
					'to_ping'               => '',
					'pinged'                => '',
				),
				$want
			)
		);
		delete_post_meta( $id, '_wp_old_slug' );
		$guid = add_query_arg( 'p', $id, trailingslashit( home_url() ) );
		// WordPress never changes a GUID itself, and a published post's GUID
		// holds the slug made from the name.
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
		$wpdb->update( $wpdb->posts, array( 'guid' => $guid ), array( 'ID' => $id ), array( '%s' ), array( '%d' ) );
		clean_post_cache( $id );
	}

	/**
	 * Delete a kept post's revisions, autosaves, and comments, which can
	 * hold the old title, text, and a commenter's name and email.
	 *
	 * @param int $id Post ID.
	 * @return bool Whether anything went.
	 */
	private function sweep_post( $id ) {
		global $wpdb;
		$id      = (int) $id;
		$changed = false;
		// Autosaves are revisions too, named <id>-autosave-v1.
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
		$children = (array) $wpdb->get_col( $wpdb->prepare( "SELECT ID FROM {$wpdb->posts} WHERE post_parent = %d AND post_type = 'revision'", $id ) );
		foreach ( $children as $child ) {
			if ( wp_delete_post( (int) $child, true ) ) {
				$changed = true;
			}
		}
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
		$comments = (array) $wpdb->get_col( $wpdb->prepare( "SELECT comment_ID FROM {$wpdb->comments} WHERE comment_post_ID = %d", $id ) );
		foreach ( $comments as $comment ) {
			if ( wp_delete_comment( (int) $comment, true ) ) {
				$changed = true;
			}
		}
		return $changed;
	}

	/**
	 * One page of this address's gifts for the export, oldest first.
	 *
	 * @param string $email  Email address.
	 * @param int    $limit  Rows.
	 * @param int    $offset Rows to skip.
	 * @return array<int,array{id:int,date:string,amount:string,currency:string,frequency:string,gateway:string}>
	 */
	public function gifts( $email, $limit, $offset ) {
		global $wpdb;
		$match = self::match_email( 'e.meta_value', $email, 'postmeta' );
		// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- $match comes from match_email(), which runs $wpdb->prepare().
		$rows = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT p.ID AS id, p.post_date AS date,
				        COALESCE( a.meta_value, '' ) AS amount, COALESCE( c.meta_value, '' ) AS currency,
				        COALESCE( f.meta_value, '' ) AS frequency, COALESCE( g.meta_value, '' ) AS gateway
				 FROM {$wpdb->postmeta} e
				 INNER JOIN {$wpdb->posts} p ON p.ID = e.post_id
				 LEFT JOIN {$wpdb->postmeta} a ON a.post_id = p.ID AND a.meta_key = '_npmp_donation_amount'
				 LEFT JOIN {$wpdb->postmeta} c ON c.post_id = p.ID AND c.meta_key = '_npmp_donation_currency'
				 LEFT JOIN {$wpdb->postmeta} f ON f.post_id = p.ID AND f.meta_key = '_npmp_donation_frequency'
				 LEFT JOIN {$wpdb->postmeta} g ON g.post_id = p.ID AND g.meta_key = '_npmp_donation_gateway'
				 WHERE e.meta_key = '_npmp_donation_email' AND p.post_type = 'npmp_donation' AND p.post_status <> 'auto-draft'
				   AND {$match}
				 ORDER BY p.ID ASC
				 LIMIT %d OFFSET %d",
				(int) $limit,
				(int) $offset
			),
			ARRAY_A
		);
		// phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$out = array();
		foreach ( (array) $rows as $row ) {
			$row['id'] = (int) $row['id'];
			$out[]     = $row;
		}
		return $out;
	}

	/**
	 * IDs of gifts that still carry this address, oldest first.
	 *
	 * @param string $email Email address.
	 * @param int    $limit Rows.
	 * @return int[]
	 */
	public function gift_ids_to_strip( $email, $limit ) {
		global $wpdb;
		$match = self::match_email( 'e.meta_value', $email, 'postmeta' );
		// IDs only: the eraser needs no amount, currency, or gateway.
		// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- $match comes from match_email(), which runs $wpdb->prepare().
		$ids = $wpdb->get_col(
			$wpdb->prepare(
				"SELECT DISTINCT p.ID FROM {$wpdb->postmeta} e
				 INNER JOIN {$wpdb->posts} p ON p.ID = e.post_id
				 WHERE e.meta_key = '_npmp_donation_email' AND p.post_type = 'npmp_donation' AND p.post_status <> 'auto-draft'
				   AND {$match}
				 ORDER BY p.ID ASC
				 LIMIT %d",
				(int) $limit
			)
		);
		// phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		return array_map( 'intval', (array) $ids );
	}

	/**
	 * Take the name, email, and payer details off a gift, and keep the
	 * date, amount, currency, frequency, gateway, and transaction ID.
	 *
	 * @param int $id Gift post ID.
	 * @return void
	 */
	public function strip_gift( $id ) {
		global $wpdb;
		$id = (int) $id;
		delete_post_meta( $id, '_npmp_donation_email' );
		// We store no name. WordPress refuses a post with no title and no
		// content unless we say an empty one is fine, for this write only.
		add_filter( 'wp_insert_post_empty_content', '__return_false', 99 );
		$this->strip_post(
			$id,
			array(
				'post_title' => '',
				'post_name'  => 'erased-' . $id,
			)
		);
		remove_filter( 'wp_insert_post_empty_content', '__return_false', 99 );
		$this->sweep_post( $id );
		update_post_meta( $id, '_npmp_privacy_erased', gmdate( 'Y-m-d H:i:s' ) );
		if ( $this->has_table( 'npmp_payment_log' ) ) {
			// The gateway's full answer can hold the payer's name, email, and
			// address. The order ID, capture ID, and status stay for disputes.
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
			$wpdb->query( $wpdb->prepare( "UPDATE {$wpdb->prefix}npmp_payment_log SET raw_response = NULL WHERE donation_id = %d AND raw_response IS NOT NULL", $id ) );
		}
		if ( function_exists( 'npmp_dashboard_donations_changed' ) ) {
			npmp_dashboard_donations_changed();
		}
	}

	/**
	 * Pro's plan rows for these contacts, read straight from Pro's table, so
	 * the answer holds with Pro off, on an older Pro, or on a newer one.
	 *
	 * @param int[] $ids Contact IDs.
	 * @return array<int,array{id:int,member_id:int,status:string,frequency:string,payment_method:string,failed_attempts:int|null,next_payment_date:string|null}>
	 */
	public function plans( array $ids ) {
		global $wpdb;
		$ids = self::int_ids( $ids );
		if ( ! $ids || ! $this->has_table( 'npmp_recurring_donations' ) ) {
			return array();
		}
		$in = implode( ',', $ids );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- IDs are integers.
		$rows = $wpdb->get_results( "SELECT * FROM {$wpdb->prefix}npmp_recurring_donations WHERE member_id IN ({$in}) ORDER BY id", ARRAY_A );
		$out  = array();
		foreach ( (array) $rows as $row ) {
			$out[] = self::plan_row( $row );
		}
		return $out;
	}

	/**
	 * One plan row as the privacy tools read it. failed_attempts and
	 * next_payment_date are null when the table has no such column (an older
	 * Pro), and next_payment_date is '' for a NULL date. Both move when a
	 * payment fails or recovers, so with the status they tell a row that
	 * changed and changed back from one that never moved (review 4, F3).
	 *
	 * @param array $row Database row.
	 * @return array{id:int,member_id:int,status:string,frequency:string,payment_method:string,failed_attempts:int|null,next_payment_date:string|null}
	 */
	private static function plan_row( array $row ) {
		return array(
			'id'                => (int) $row['id'],
			'member_id'         => (int) ( $row['member_id'] ?? 0 ),
			'status'            => (string) ( $row['status'] ?? '' ),
			'frequency'         => (string) ( $row['frequency'] ?? '' ),
			'payment_method'    => (string) ( $row['payment_method'] ?? '' ),
			'failed_attempts'   => isset( $row['failed_attempts'] ) ? (int) $row['failed_attempts'] : null,
			'next_payment_date' => array_key_exists( 'next_payment_date', $row ) ? (string) $row['next_payment_date'] : null,
		);
	}

	/**
	 * How many of Pro's rows name this person: custom field values, group
	 * memberships, automation log rows, queued automation emails, Mailer
	 * queue rows, and plans that still carry a payment method. Only Pro's
	 * eraser clears these.
	 *
	 * @param string $email Email address.
	 * @param int[]  $ids   Contact IDs.
	 * @return int
	 */
	public function pro_leftovers( $email, array $ids ) {
		global $wpdb;
		$lower = npmp_mb_lower( trim( (string) $email ) );
		$ids   = self::int_ids( $ids );
		$in    = $ids ? implode( ',', $ids ) : '0';
		$count = 0;
		// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- IDs are integers, table names fixed.
		if ( $ids && $this->has_table( 'npmp_custom_fields' ) ) {
			$count += (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$wpdb->prefix}npmp_custom_fields WHERE entity_type = 'member' AND entity_id IN ({$in})" );
		}
		if ( $ids ) {
			$count += (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$wpdb->term_relationships} r INNER JOIN {$wpdb->term_taxonomy} t ON t.term_taxonomy_id = r.term_taxonomy_id WHERE t.taxonomy = 'npmp_group' AND r.object_id IN ({$in})" );
		}
		if ( $this->has_table( 'npmp_automation_log' ) ) {
			// match_email() runs $wpdb->prepare(), so $match is already prepared.
			$match  = self::match_email( 'recipient_email', $email, 'npmp_automation_log' );
			$count += (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$wpdb->prefix}npmp_automation_log WHERE {$match}" );
		}
		if ( $this->has_table( 'npmp_mailer_queue' ) ) {
			// The payload is JSON, which may write an accented letter as \u00e9,
			// so the LIKE only narrows the rows and PHP decides.
			$like = '%' . $wpdb->esc_like( self::ascii_part( $lower ) ) . '%';
			foreach ( (array) $wpdb->get_col( $wpdb->prepare( "SELECT payload FROM {$wpdb->prefix}npmp_mailer_queue WHERE LOWER( payload ) LIKE %s", $like ) ) as $payload ) {
				$data = json_decode( (string) $payload, true );
				// A pending delete is Pro's request to the Mailer, not data to erase.
				if ( is_array( $data ) && empty( $data['deleted'] ) && npmp_mb_lower( trim( (string) ( $data['email'] ?? '' ) ) ) === $lower ) {
					++$count;
				}
			}
		}
		// phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		foreach ( $this->plans( $ids ) as $plan ) {
			if ( '' !== $plan['payment_method'] ) {
				++$count;
			}
		}
		foreach ( (array) _get_cron_array() as $hooks ) {
			foreach ( (array) ( $hooks['npmp_send_automation_email'] ?? array() ) as $event ) {
				if ( npmp_mb_lower( trim( (string) ( $event['args'][1] ?? '' ) ) ) === $lower ) {
					++$count;
				}
			}
		}
		return $count;
	}

	/**
	 * The longest run of plain ASCII in an address, for a LIKE that narrows
	 * JSON rows before PHP compares them.
	 *
	 * @param string $text Lowercase address.
	 * @return string
	 */
	public static function ascii_part( $text ) {
		$parts = preg_split( '/[^\x20-\x7e]+/', (string) $text );
		usort(
			$parts,
			static function ( $a, $b ) {
				return strlen( $b ) - strlen( $a );
			}
		);
		return (string) ( $parts[0] ?? '' );
	}

	/**
	 * Primary keys of rows that match, read without locking anything, so the
	 * delete that follows locks only these rows. The email column has no
	 * index, so a LOWER() match reads the whole table once. We do that once
	 * per request, never once per page.
	 *
	 * @param string $table Prefix-less table name.
	 * @param string $where SQL condition, already prepared.
	 * @return int[]
	 */
	private function ids_where( $table, $where ) {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Fixed table name, prepared condition.
		return array_map( 'intval', (array) $wpdb->get_col( "SELECT id FROM {$wpdb->prefix}{$table} WHERE {$where}" ) );
	}

	/**
	 * Delete rows by primary key, 500 at a time.
	 *
	 * @param string $table Prefix-less table name.
	 * @param int[]  $ids   Row IDs.
	 * @return int Rows deleted.
	 */
	private function delete_ids( $table, array $ids ) {
		global $wpdb;
		$deleted = 0;
		foreach ( array_chunk( self::int_ids( $ids ), 500 ) as $chunk ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Fixed table name from our own code, one %d per ID.
			$deleted += (int) $wpdb->query( $wpdb->prepare( "DELETE FROM {$wpdb->prefix}{$table} WHERE id IN (" . implode( ',', array_fill( 0, count( $chunk ), '%d' ) ) . ')', $chunk ) );
		}
		return $deleted;
	}

	/**
	 * Newsletters sent to this address, for the export.
	 *
	 * @param string $email Email address.
	 * @return int
	 */
	public function count_sent( $email ) {
		global $wpdb;
		if ( ! $this->has_table( 'npmp_newsletter_queue' ) ) {
			return 0;
		}
		$match = self::match_email( 'email', $email, 'npmp_newsletter_queue' );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- $match comes from match_email(), which runs $wpdb->prepare().
		return (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$wpdb->prefix}npmp_newsletter_queue WHERE status = 'sent' AND {$match}" );
	}

	/**
	 * Delete this person's newsletter and digest queue rows, any status:
	 * rows with the address in any letter case, and newsletter rows that
	 * name one of the contacts.
	 *
	 * @param string $email Email address.
	 * @param int[]  $ids   Contact IDs.
	 * @return int Rows deleted.
	 */
	public function delete_queue( $email, array $ids = array() ) {
		global $wpdb;
		$ids     = self::int_ids( $ids );
		$deleted = 0;
		if ( $this->has_table( 'npmp_newsletter_queue' ) ) {
			$match    = self::match_email( 'email', $email, 'npmp_newsletter_queue' );
			$where    = $ids ? '( ' . $match . ' OR user_id IN (' . implode( ',', $ids ) . ') )' : $match;
			$deleted += $this->delete_ids( 'npmp_newsletter_queue', $this->ids_where( 'npmp_newsletter_queue', $where ) );
		}
		if ( $this->has_table( 'npmp_digest_queue' ) ) {
			$deleted += $this->delete_ids( 'npmp_digest_queue', $this->ids_where( 'npmp_digest_queue', self::match_email( 'email', $email, 'npmp_digest_queue' ) ) );
		}
		return $deleted;
	}

	/**
	 * Open and click rows for these contacts.
	 *
	 * @param int[] $ids Contact IDs.
	 * @return array{opens:int,clicks:int}
	 */
	public function count_tracking( array $ids ) {
		global $wpdb;
		$out = array(
			'opens'  => 0,
			'clicks' => 0,
		);
		$ids = self::int_ids( $ids );
		if ( ! $ids ) {
			return $out;
		}
		$in = implode( ',', $ids );
		foreach ( array( 'opens', 'clicks' ) as $kind ) {
			if ( $this->has_table( 'npmp_newsletter_' . $kind ) ) {
				// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- IDs are integers.
				$out[ $kind ] = (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$wpdb->prefix}npmp_newsletter_{$kind} WHERE user_id IN ({$in})" );
			}
		}
		return $out;
	}

	/**
	 * Delete open and click rows for these contacts.
	 *
	 * @param int[] $ids Contact IDs.
	 * @return int Rows deleted.
	 */
	public function delete_tracking( array $ids ) {
		global $wpdb;
		$ids = self::int_ids( $ids );
		if ( ! $ids ) {
			return 0;
		}
		$in      = implode( ',', $ids );
		$deleted = 0;
		foreach ( array( 'opens', 'clicks' ) as $kind ) {
			$table = 'npmp_newsletter_' . $kind;
			if ( $this->has_table( $table ) ) {
				// Opens lead their unique key with user_id. Clicks have no index on
				// it, so we read once and delete by primary key.
				$deleted += $this->delete_ids( $table, $this->ids_where( $table, "user_id IN ({$in})" ) );
			}
		}
		return $deleted;
	}

	/**
	 * Rows in the tables from before contacts and gifts became posts, for the
	 * export: only the columns in LEGACY_COLUMNS, in that order.
	 *
	 * @param string $email Email address.
	 * @return array<string,array<int,array<string,string>>> Rows by table name.
	 */
	public function legacy_rows( $email ) {
		global $wpdb;
		$out = array();
		foreach ( self::LEGACY_COLUMNS as $name => $columns ) {
			if ( ! $this->has_table( $name ) ) {
				continue;
			}
			$match = self::match_email( 'email', $email, $name );
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Fixed table name, prepared match.
			$rows = (array) $wpdb->get_results( "SELECT * FROM {$wpdb->prefix}{$name} WHERE {$match} ORDER BY id", ARRAY_A );
			foreach ( $rows as $row ) {
				$kept = array();
				foreach ( $columns as $column ) {
					if ( array_key_exists( $column, $row ) ) {
						$kept[ $column ] = null === $row[ $column ] ? '' : (string) $row[ $column ];
					}
				}
				$out[ $name ][] = $kept;
			}
		}
		return $out;
	}

	/**
	 * Clean the tables from before contacts and gifts became posts. The
	 * one-time migrations copied them and left the rows behind.
	 *
	 * @param string $email Email address.
	 * @return array{removed:int,retained:int}
	 */
	public function erase_legacy( $email ) {
		global $wpdb;
		$out = array(
			'removed'  => 0,
			'retained' => 0,
		);
		foreach ( array_keys( self::LEGACY_COLUMNS ) as $name ) {
			if ( ! $this->has_table( $name ) ) {
				continue;
			}
			$match = self::match_email( 'email', $email, $name );
			// Old gift rows stay for the books without the name and email.
			// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Fixed table name, prepared match.
			if ( 'npmp_donations' === $name ) {
				$out['retained'] += (int) $wpdb->query( "UPDATE {$wpdb->prefix}{$name} SET name = '', email = '' WHERE {$match}" );
			} else {
				$out['removed'] += (int) $wpdb->query( "DELETE FROM {$wpdb->prefix}{$name} WHERE {$match}" );
			}
			// phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		}
		return $out;
	}

	/**
	 * One plan row, or null.
	 *
	 * @param int $id Plan row ID.
	 * @return array{id:int,member_id:int,status:string,frequency:string,payment_method:string}|null
	 */
	public function plan( $id ) {
		global $wpdb;
		if ( ! $this->has_table( 'npmp_recurring_donations' ) ) {
			return null;
		}
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
		$row = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$wpdb->prefix}npmp_recurring_donations WHERE id = %d", (int) $id ), ARRAY_A );
		return $row ? self::plan_row( $row ) : null;
	}

	/**
	 * Mark a plan row cancelled and drop its payment method, only while the
	 * row still reads what we read: its status and, when the row was given,
	 * its failed attempts and next payment date.
	 *
	 * @param int        $id     Plan row ID.
	 * @param string     $status Status the row has now.
	 * @param array|null $plan   The row as plan() read it, or null for the status alone.
	 * @return bool Whether the row changed.
	 */
	public function mark_plan_cancelled( $id, $status, $plan = null ) {
		global $wpdb;
		$where = $wpdb->prepare( 'id = %d AND status = %s', (int) $id, (string) $status );
		if ( is_array( $plan ) && isset( $plan['failed_attempts'] ) ) {
			$where .= $wpdb->prepare( ' AND failed_attempts = %d', (int) $plan['failed_attempts'] );
		}
		if ( is_array( $plan ) && isset( $plan['next_payment_date'] ) ) {
			$where .= '' === $plan['next_payment_date'] ? ' AND next_payment_date IS NULL' : $wpdb->prepare( ' AND next_payment_date = %s', $plan['next_payment_date'] );
		}
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Fixed table name, $where built from prepare() alone.
		return 1 === (int) $wpdb->query( "UPDATE {$wpdb->prefix}npmp_recurring_donations SET status = 'cancelled', payment_method = '' WHERE {$where}" );
	}

	/**
	 * Addresses with an erase request that isn't finished, newest first.
	 * We read every open request, 500 IDs a page, so a site with a long
	 * backlog still reaches its oldest request.
	 *
	 * @return string[]
	 */
	public function open_erase_emails() {
		$out  = array();
		$page = 1;
		do {
			// Whole rows in one query a page, with no cache priming, so the
			// titles cost no query per request (review 4, F2).
			$posts = (array) get_posts(
				array(
					'post_type'              => 'user_request',
					'name'                   => 'remove_personal_data',
					'post_status'            => array( 'request-pending', 'request-confirmed' ),
					'posts_per_page'         => self::OPEN_REQUESTS_PAGE,
					'paged'                  => $page,
					'orderby'                => 'ID',
					'order'                  => 'DESC',
					'no_found_rows'          => true,
					'cache_results'          => false,
					'update_post_meta_cache' => false,
					'update_post_term_cache' => false,
				)
			);
			foreach ( $posts as $post ) {
				$email = trim( (string) ( is_object( $post ) ? $post->post_title : '' ) );
				if ( '' !== $email && ! isset( $out[ npmp_mb_lower( $email ) ] ) ) {
					$out[ npmp_mb_lower( $email ) ] = $email;
				}
			}
			$count = count( $posts );
			++$page;
		} while ( self::OPEN_REQUESTS_PAGE === $count );
		return array_values( $out );
	}
}
