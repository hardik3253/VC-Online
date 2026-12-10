<?php
/**
 * Plugin Name: VC Tutor LMS Sales CSV Export
 * Description: Adds a CSV export button and status filter for Tutor LMS Reports > Sales using Tutor LMS earnings records.
 * Version: 1.1.0
 * Author: VC Online
 * Requires at least: 5.8
 * Requires PHP: 7.4
 * License: GPL-2.0-or-later
 * Text Domain: vc-tutor-sales-export
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class VC_Tutor_Sales_CSV_Export {
	const VERSION = '1.1.0';
	const ACTION  = 'vctutor_export_sales_csv';

	public function __construct() {
		add_action( 'admin_menu', array( $this, 'add_tools_page' ) );
		add_action( 'admin_enqueue_scripts', array( $this, 'maybe_add_sales_button' ) );
		add_action( 'admin_post_' . self::ACTION, array( $this, 'export_csv' ) );
		add_filter( 'tutor_report_view_file_path', array( $this, 'filter_sales_report_view' ), 10, 2 );
	}

	/**
	 * Override the Tutor Pro Sales report view so a Status filter can be included
	 * inside Tutor's native filter dropdown without editing Tutor Pro files.
	 *
	 * @param string $view_file Original view file path.
	 * @param string $page      Current report sub-page slug.
	 * @return string
	 */
	public function filter_sales_report_view( $view_file, $page ) {
		if ( 'sales' !== $page ) {
			return $view_file;
		}
		if (
			! defined( 'TUTOR_VERSION' )
			|| ! function_exists( 'tutor' )
			|| ! function_exists( 'TUTOR_REPORT' )
			|| ! class_exists( 'TUTOR\Input' )
			|| ! class_exists( 'Tutor\Models\CourseModel' )
		) {
			return $view_file;
		}
		$sales_page_template = TUTOR_REPORT()->path . 'views/pages/sales/sales-page.php';
		$filters_template    = tutor()->path . 'views/elements/list-filters.php';
		$custom_view         = plugin_dir_path( __FILE__ ) . 'views/sales-report.php';

		if ( file_exists( $sales_page_template ) && file_exists( $filters_template ) && file_exists( $custom_view ) ) {
			return $custom_view;
		}

		return $view_file;
	}

	/**
	 * Build status filter options used on both the Sales Report dropdown and Tools page.
	 *
	 * @return array<int, array<string, string>>
	 */
	public static function get_status_options() {
		$defaults = array(
			''           => __( 'All Statuses', 'vc-tutor-sales-export' ),
			'completed'  => __( 'Completed', 'vc-tutor-sales-export' ),
			'pending'    => __( 'Pending', 'vc-tutor-sales-export' ),
			'incomplete' => __( 'Incomplete', 'vc-tutor-sales-export' ),
			'processing' => __( 'Processing', 'vc-tutor-sales-export' ),
			'on-hold'    => __( 'On Hold', 'vc-tutor-sales-export' ),
			'cancelled'  => __( 'Cancelled', 'vc-tutor-sales-export' ),
			'failed'     => __( 'Failed', 'vc-tutor-sales-export' ),
			'refunded'   => __( 'Refunded', 'vc-tutor-sales-export' ),
			'trash'      => __( 'Trash', 'vc-tutor-sales-export' ),
		);

		$options = array();
		foreach ( $defaults as $key => $title ) {
			$options[] = array(
				'key'   => $key,
				'title' => $title,
			);
		}

		return $options;
	}

	/**
	 * Expand a selected status slug into equivalent database status values.
	 *
	 * @param string $status Normalized status slug.
	 * @return array<int, string>
	 */
	public static function expand_status_aliases( $status ) {
		$status = strtolower( trim( (string) $status ) );
		if ( '' === $status ) {
			return array();
		}

		$map = array(
			'completed'  => array( 'completed', 'wc-completed' ),
			'pending'    => array( 'pending', 'wc-pending' ),
			'incomplete' => array( 'incomplete' ),
			'processing' => array( 'processing', 'wc-processing' ),
			'on-hold'    => array( 'on-hold', 'on_hold', 'wc-on-hold' ),
			'cancelled'  => array( 'cancelled', 'canceled', 'wc-cancelled', 'wc-canceled' ),
			'canceled'   => array( 'cancelled', 'canceled', 'wc-cancelled', 'wc-canceled' ),
			'failed'     => array( 'failed', 'fail', 'wc-failed' ),
			'fail'       => array( 'failed', 'fail', 'wc-failed' ),
			'refunded'   => array( 'refunded', 'wc-refunded' ),
			'trash'      => array( 'trash' ),
		);

		return isset( $map[ $status ] ) ? $map[ $status ] : array( $status );
	}

	/**
	 * Fetch paginated Sales Report rows with optional status filtering.
	 *
	 * Mirrors TUTOR_REPORT\Report::sales_list() while adding prepared status filtering.
	 *
	 * @param int    $offset    Query offset.
	 * @param int    $limit     Rows per page.
	 * @param string $course_id Optional course ID filter.
	 * @param string $date      Optional YYYY-MM-DD date filter.
	 * @param string $order     Sort direction (ASC or DESC).
	 * @param string $search    Optional course title search term.
	 * @param string $status    Optional order status filter.
	 * @return array{list: array<int, object>, total: int}
	 */
	public static function get_sales_report_list( $offset = 0, $limit = 10, $course_id = '', $date = '', $order = 'DESC', $search = '', $status = '' ) {
		global $wpdb;

		$offset    = max( 0, (int) $offset );
		$limit     = max( 1, (int) $limit );
		$course_id = '' !== (string) $course_id ? absint( $course_id ) : 0;
		$date      = self::sanitize_date( $date );
		$order     = 'ASC' === strtoupper( (string) $order ) ? 'ASC' : 'DESC';
		$search    = sanitize_text_field( (string) $search );
		$status    = sanitize_key( (string) $status );

		$where_clauses = array(
			'meta.meta_key = %s',
			'post.post_type = %s',
			'course.post_title LIKE %s',
		);
		$params        = array(
			'_tutor_enrolled_by_order_id',
			'tutor_enrolled',
			'%' . $wpdb->esc_like( $search ) . '%',
		);

		if ( $course_id > 0 ) {
			$where_clauses[] = 'course.ID = %d';
			$params[]        = $course_id;
		}

		if ( '' !== $date ) {
			$where_clauses[] = 'DATE(post.post_date) = %s';
			$params[]        = $date;
		}

		$status_aliases = self::expand_status_aliases( $status );
		if ( ! empty( $status_aliases ) ) {
			$placeholders    = implode( ', ', array_fill( 0, count( $status_aliases ), '%s' ) );
			$where_clauses[] = "LOWER(post.post_status) IN ({$placeholders})";
			$params          = array_merge( $params, $status_aliases );
		}

		$where_sql = implode( ' AND ', $where_clauses );
		$base_from = "FROM {$wpdb->posts} AS post
			INNER JOIN {$wpdb->posts} AS course ON course.ID = post.post_parent
			INNER JOIN {$wpdb->postmeta} AS meta ON post.ID = meta.post_id
			WHERE {$where_sql}";

		$list_params   = array_merge( $params, array( $offset, $limit ) );
		$list_sql      = "SELECT post.ID, post.post_parent, post.post_author, post.post_status, post.post_date, meta.meta_value AS order_id {$base_from} ORDER BY post.post_modified {$order} LIMIT %d, %d";
		$sales         = $wpdb->get_results( $wpdb->prepare( $list_sql, $list_params ) ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
		$total_sql     = "SELECT COUNT(*) {$base_from}";
		$total_items   = (int) $wpdb->get_var( $wpdb->prepare( $total_sql, $params ) ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared

		return array(
			'list'  => is_array( $sales ) ? $sales : array(),
			'total' => $total_items,
		);
	}

	/** Add a reliable fallback export page under Tools. */
	public function add_tools_page() {
		add_management_page(
			__( 'Tutor LMS Sales CSV Export', 'vc-tutor-sales-export' ),
			__( 'Tutor Sales CSV Export', 'vc-tutor-sales-export' ),
			'manage_tutor',
			'vc-tutor-sales-export',
			array( $this, 'render_tools_page' )
		);
	}

	public function render_tools_page() {
		if ( ! current_user_can( 'manage_tutor' ) && ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You do not have permission to export Tutor LMS sales.', 'vc-tutor-sales-export' ) );
		}
		$status_options = self::get_status_options();
		?>
		<div class="wrap">
			<h1><?php esc_html_e( 'Tutor LMS Sales CSV Export', 'vc-tutor-sales-export' ); ?></h1>
			<p><?php esc_html_e( 'Export all Tutor LMS sales records (not only the rows visible on the current page).', 'vc-tutor-sales-export' ); ?></p>
			<form method="get" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" style="display:flex;align-items:center;gap:10px;flex-wrap:wrap;margin:16px 0;">
				<input type="hidden" name="action" value="<?php echo esc_attr( self::ACTION ); ?>" />
				<?php wp_nonce_field( self::ACTION, '_wpnonce', false ); ?>
				<label for="vctutor-tools-status" class="screen-reader-text"><?php esc_html_e( 'Status', 'vc-tutor-sales-export' ); ?></label>
				<select id="vctutor-tools-status" name="status">
					<?php foreach ( $status_options as $option ) : ?>
						<option value="<?php echo esc_attr( $option['key'] ); ?>"><?php echo esc_html( $option['title'] ); ?></option>
					<?php endforeach; ?>
				</select>
				<button type="submit" class="button button-primary"><?php esc_html_e( 'Download Sales CSV', 'vc-tutor-sales-export' ); ?></button>
			</form>
			<p class="description"><?php esc_html_e( 'The CSV contains Order ID, Course, Instructor, Date, Status and Price.', 'vc-tutor-sales-export' ); ?></p>
		</div>
		<?php
	}

	/** Inject a Tutor-styled Download Sales CSV button right before the Filters button on Reports > Sales. */
	public function maybe_add_sales_button( $hook_suffix ) {
		if ( ! current_user_can( 'manage_tutor' ) && ! current_user_can( 'manage_options' ) ) {
			return;
		}

		$page     = isset( $_GET['page'] ) ? sanitize_key( wp_unslash( $_GET['page'] ) ) : '';
		$sub_page = isset( $_GET['sub_page'] ) ? sanitize_key( wp_unslash( $_GET['sub_page'] ) ) : 'overview';
		$screen   = function_exists( 'get_current_screen' ) ? get_current_screen() : null;

		$is_tutor_admin = ( false !== stripos( (string) $hook_suffix, 'tutor' ) ) || ( false !== stripos( $page, 'tutor' ) );
		$is_report_page = ( false !== stripos( $page, 'report' ) ) || ( $screen && false !== stripos( (string) $screen->id, 'tutor' ) && false !== stripos( (string) $screen->id, 'report' ) );

		if ( ! $is_tutor_admin || ! $is_report_page || 'sales' !== $sub_page ) {
			return;
		}

		$base_export_url = wp_nonce_url( admin_url( 'admin-post.php?action=' . self::ACTION ), self::ACTION );

		$css = '#vctutor-sales-export-button{'
			. 'display:inline-flex;align-items:center;justify-content:center;gap:8px;'
			. 'height:40px;padding:0 14px;margin:0;'
			. 'border-radius:6px;border:1px solid var(--tutor-color-primary,#3e64de);'
			. 'background-color:var(--tutor-color-primary,#3e64de);color:#fff;'
			. 'font-size:14px;font-weight:500;line-height:1;white-space:nowrap;'
			. 'text-decoration:none;cursor:pointer;box-sizing:border-box;flex:0 0 auto;'
			. 'transition:background-color .2s ease-in-out,border-color .2s ease-in-out;'
			. '}'
			. '#vctutor-sales-export-button:hover,#vctutor-sales-export-button:focus{'
			. 'background-color:var(--tutor-color-primary-hover,#2d51c5);'
			. 'border-color:var(--tutor-color-primary-hover,#2d51c5);'
			. 'color:#fff;box-shadow:none;outline:none;'
			. '}'
			. '#vctutor-sales-export-button svg{width:16px;height:16px;flex-shrink:0;}';

		wp_register_style( 'vctutor-sales-export-style', false, array(), self::VERSION );
		wp_enqueue_style( 'vctutor-sales-export-style' );
		wp_add_inline_style( 'vctutor-sales-export-style', $css );

		$svg_icon = '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">'
			. '<path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4"/>'
			. '<polyline points="7 10 12 15 17 10"/>'
			. '<line x1="12" y1="15" x2="12" y2="3"/>'
			. '</svg>';

		$script = 'document.addEventListener("DOMContentLoaded",function(){'
			. 'if(document.getElementById("vctutor-sales-export-button")){return;}'
			. 'var root=document.getElementById("tutor-report-sales")||document.querySelector(".tutor-report-content")||document.querySelector("#wpbody-content");'
			. 'if(!root){return;}'
			. 'var filtersWrap=root.querySelector(".tutor-wp-dashboard-filters");'
			. 'var exportUrl=new URL(' . wp_json_encode( html_entity_decode( $base_export_url, ENT_QUOTES, 'UTF-8' ) ) . ');'
			. 'var pageParams=new URLSearchParams(window.location.search);'
			. '["status","course-id","date","search","order"].forEach(function(k){'
			. 'var v=pageParams.get(k);if(v){exportUrl.searchParams.set(k,v);}'
			. '});'
			. 'var link=document.createElement("a");'
			. 'link.id="vctutor-sales-export-button";'
			. 'link.href=exportUrl.toString();'
			. 'link.innerHTML=' . wp_json_encode( $svg_icon . '<span>' . esc_html__( 'Download Sales CSV', 'vc-tutor-sales-export' ) . '</span>' ) . ';'
			. 'if(filtersWrap&&filtersWrap.parentNode){'
			. 'filtersWrap.parentNode.insertBefore(link,filtersWrap);'
			. '}else{'
			. 'var fallbackBar=root.querySelector(".tutor-wp-dashboard-course-filter, .tutor-admin-container");'
			. 'if(fallbackBar){fallbackBar.insertBefore(link,fallbackBar.firstChild);}'
			. '}'
			. '});';

		wp_register_script( 'vctutor-sales-export-inline', '', array(), self::VERSION, true );
		wp_enqueue_script( 'vctutor-sales-export-inline' );
		wp_add_inline_script( 'vctutor-sales-export-inline', $script );
	}

	/** Stream CSV built from Tutor LMS earnings rows, respecting active filters. */
	public function export_csv() {
		if ( ! current_user_can( 'manage_tutor' ) && ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You do not have permission to export Tutor LMS sales.', 'vc-tutor-sales-export' ), 403 );
		}
		check_admin_referer( self::ACTION );

		global $wpdb;
		$table = $wpdb->prefix . 'tutor_earnings';
		if ( ! $this->table_exists( $table ) ) {
			wp_die( esc_html__( 'Tutor LMS earnings table was not found. Confirm Tutor LMS is active and its database tables are installed.', 'vc-tutor-sales-export' ) );
		}

		$columns    = $wpdb->get_col( "SHOW COLUMNS FROM `{$table}`", 0 ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$column_map = array_fill_keys( is_array( $columns ) ? $columns : array(), true );
		$required   = array( 'order_id', 'course_id' );
		foreach ( $required as $required_column ) {
			if ( empty( $column_map[ $required_column ] ) ) {
				wp_die( esc_html__( 'The Tutor LMS earnings table has an unexpected structure. Please share the Tutor LMS version and table columns with your developer.', 'vc-tutor-sales-export' ) );
			}
		}

		$date_column       = $this->first_existing_column( $column_map, array( 'created_at', 'created_at_gmt', 'date_created', 'updated_at' ) );
		$price_column      = $this->first_existing_column( $column_map, array( 'course_price_grand_total', 'course_price_total' ) );
		$status_column     = ! empty( $column_map['order_status'] ) ? 'order_status' : '';
		$instructor_column = ! empty( $column_map['user_id'] ) ? 'user_id' : '';

		$status    = isset( $_GET['status'] ) ? sanitize_key( wp_unslash( $_GET['status'] ) ) : '';
		$course_id = isset( $_GET['course-id'] ) ? absint( $_GET['course-id'] ) : 0;
		$date      = isset( $_GET['date'] ) ? self::sanitize_date( wp_unslash( $_GET['date'] ) ) : '';
		$search    = isset( $_GET['search'] ) ? sanitize_text_field( wp_unslash( $_GET['search'] ) ) : '';
		$order     = isset( $_GET['order'] ) && 'ASC' === strtoupper( sanitize_key( wp_unslash( $_GET['order'] ) ) ) ? 'ASC' : 'DESC';

		$select = array(
			'earning.order_id AS order_id',
			'earning.course_id AS course_id',
			$status_column ? 'earning.' . $status_column . ' AS order_status' : "'' AS order_status",
			$instructor_column ? 'earning.' . $instructor_column . ' AS instructor_id' : '0 AS instructor_id',
			$price_column ? 'earning.' . $price_column . ' AS sale_price' : '0 AS sale_price',
			$date_column ? 'earning.' . $date_column . ' AS sale_date' : "'' AS sale_date",
		);

		$where  = array( '1=1' );
		$params = array();

		if ( $course_id > 0 ) {
			$where[]  = 'earning.course_id = %d';
			$params[] = $course_id;
		}

		if ( '' !== $date && $date_column ) {
			$where[]  = "DATE(earning.{$date_column}) = %s";
			$params[] = $date;
		}

		if ( '' !== $search ) {
			$like     = '%' . $wpdb->esc_like( $search ) . '%';
			$where[]  = '(course.post_title LIKE %s OR CAST(earning.order_id AS CHAR) LIKE %s)';
			$params[] = $like;
			$params[] = $like;
		}

		$status_aliases = self::expand_status_aliases( $status );
		if ( ! empty( $status_aliases ) && $status_column ) {
			$placeholders = implode( ', ', array_fill( 0, count( $status_aliases ), '%s' ) );
			$where[]      = "LOWER(earning.{$status_column}) IN ({$placeholders})";
			$params       = array_merge( $params, $status_aliases );
		}

		$sql = 'SELECT ' . implode( ', ', $select )
			. " FROM `{$table}` earning"
			. " LEFT JOIN {$wpdb->posts} course ON course.ID = earning.course_id"
			. ' WHERE ' . implode( ' AND ', $where )
			. " ORDER BY earning.order_id {$order}";

		if ( ! empty( $params ) ) {
			$sql = $wpdb->prepare( $sql, $params ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
		}
		$rows = $wpdb->get_results( $sql, ARRAY_A ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared

		$filename_suffix = $status ? '-' . $status : '';
		if ( ! headers_sent() ) {
			nocache_headers();
			header( 'Content-Type: text/csv; charset=utf-8' );
			header( 'Content-Disposition: attachment; filename=tutor-lms-sales' . $filename_suffix . '-' . gmdate( 'Y-m-d-His' ) . '.csv' );
		}

		$output = fopen( 'php://output', 'w' );
		if ( false === $output ) {
			exit;
		}
		// UTF-8 BOM helps Excel display Gujarati and other Unicode text correctly.
		fwrite( $output, "\xEF\xBB\xBF" );
		fputcsv( $output, array( 'Order ID', 'Course', 'Instructor', 'Date', 'Status', 'Price' ) );

		foreach ( (array) $rows as $row ) {
			$row_course_id     = absint( $row['course_id'] );
			$instructor_id     = absint( $row['instructor_id'] );
			$course_name       = $row_course_id ? get_the_title( $row_course_id ) : '';
			$instructor        = $instructor_id ? get_the_author_meta( 'display_name', $instructor_id ) : '';
			$resolved_date     = $this->resolve_order_date( $row );
			$resolved_status   = $this->resolve_order_status( $row['order_status'], absint( $row['order_id'] ) );
			$price             = is_numeric( $row['sale_price'] ) ? (string) $row['sale_price'] : '';

			fputcsv(
				$output,
				array(
					absint( $row['order_id'] ),
					$this->safe_csv_text( $course_name ),
					$this->safe_csv_text( $instructor ),
					$resolved_date,
					$this->safe_csv_text( $resolved_status ),
					$price,
				)
			);
		}

		fclose( $output );
		exit;
	}

	private static function sanitize_date( $date ) {
		$date = sanitize_text_field( (string) $date );
		if ( preg_match( '/^\d{4}-\d{2}-\d{2}$/', $date ) ) {
			return $date;
		}
		return '';
	}

	private function table_exists( $table ) {
		global $wpdb;
		$found = $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $table ) ) );
		return $found === $table;
	}

	private function first_existing_column( $column_map, $candidates ) {
		foreach ( $candidates as $candidate ) {
			if ( isset( $column_map[ $candidate ] ) ) {
				return $candidate;
			}
		}
		return '';
	}

	private function resolve_order_date( $row ) {
		$date_value = isset( $row['sale_date'] ) ? $row['sale_date'] : '';
		if ( $date_value ) {
			$timestamp = is_numeric( $date_value ) ? (int) $date_value : strtotime( $date_value );
			if ( $timestamp ) {
				return wp_date( 'Y-m-d H:i:s', $timestamp );
			}
		}

		$order_id = absint( $row['order_id'] );
		if ( function_exists( 'wc_get_order' ) ) {
			$order = wc_get_order( $order_id );
			if ( $order ) {
				$created = $order->get_date_created();
				if ( $created ) {
					return $created->date_i18n( 'Y-m-d H:i:s' );
				}
			}
		}

		return '';
	}

	private function resolve_order_status( $status, $order_id ) {
		if ( '' !== (string) $status ) {
			return ucfirst( str_replace( array( '_', '-' ), ' ', (string) $status ) );
		}
		if ( function_exists( 'wc_get_order' ) ) {
			$order = wc_get_order( $order_id );
			if ( $order ) {
				return wc_get_order_status_name( $order->get_status() );
			}
		}
		return '';
	}

	/** Prevent spreadsheet formula injection in text cells. */
	private function safe_csv_text( $value ) {
		$value = (string) $value;
		if ( preg_match( '/^[\s]*[=+@\-]/u', $value ) ) {
			$value = "'" . $value;
		}
		return $value;
	}
}

new VC_Tutor_Sales_CSV_Export();
