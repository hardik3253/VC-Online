<?php
/**
 * Custom Sales Report view extending Tutor Pro's Sales report with a Status filter.
 *
 * @package VC_Tutor_Sales_CSV_Export
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

use TUTOR\Input;
use Tutor\Models\CourseModel;

$course_id = Input::get( 'course-id', '' );
$order     = Input::get( 'order', 'DESC' );
$date      = Input::get( 'date', '' );
$search    = Input::get( 'search', '' );
$status    = Input::get( 'status', '' );

$current_page  = max( 1, Input::get( 'paged', 1, Input::TYPE_INT ) );
$item_per_page = max( 1, (int) tutor_utils()->get_option( 'pagination_per_page', 10 ) );
$offset        = ( $item_per_page * $current_page ) - $item_per_page;

$sales_list  = VC_Tutor_Sales_CSV_Export::get_sales_report_list( $offset, $item_per_page, $course_id, $date, $order, $search, $status );
$lists       = $sales_list['list'];
$total_items = $sales_list['total'];

$filters = array(
	'filters' => array(
		array(
			'label'      => __( 'Courses', 'tutor-pro' ),
			'field_type' => 'select',
			'field_name' => 'course-id',
			'options'    => CourseModel::get_course_dropdown_options(),
			'searchable' => true,
			'value'      => $course_id,
		),
		array(
			'label'      => __( 'Status', 'vc-tutor-sales-export' ),
			'field_type' => 'select',
			'field_name' => 'status',
			'options'    => VC_Tutor_Sales_CSV_Export::get_status_options(),
			'searchable' => false,
			'show_label' => true,
			'value'      => $status,
		),
		array(
			'label'      => __( 'Date', 'tutor-pro' ),
			'field_type' => 'date',
			'field_name' => 'date',
			'show_label' => true,
			'value'      => $date,
		),
	),
);

$filters_template = tutor()->path . 'views/elements/list-filters.php';

include TUTOR_REPORT()->path . 'views/pages/sales/sales-page.php';
