/**
 * WooCommerce Analytics > Orders: "Priority" filter and column.
 *
 * The filter adds the wpp_priority query parameter, which the server turns into
 * SQL clauses for the table and the charts. The column reads the wpp_priority
 * flag the server adds to each row; its value is also used by the CSV download.
 */
( function ( hooks, config ) {
	'use strict';

	if ( ! hooks || ! config ) {
		return;
	}

	var labels = config.labels || {};
	var param = config.param || 'wpp_priority';
	var field = config.field || 'wpp_priority';

	hooks.addFilter( 'woocommerce_admin_orders_report_filters', 'wpp/priority-filter', function ( filters ) {
		return ( filters || [] ).concat( [
			{
				label: labels.filter,
				staticParams: [ 'chartType', 'paged', 'per_page' ],
				param: param,
				showFilters: function () {
					return true;
				},
				defaultValue: 'all',
				filters: [
					{ label: labels.all, value: 'all' },
					{ label: labels.priority, value: 'priority' },
					{ label: labels.notPriority, value: 'not_priority' },
				],
			},
		] );
	} );

	// Keep the filter when moving between report pages and date ranges.
	hooks.addFilter( 'woocommerce_admin_persisted_queries', 'wpp/priority-filter', function ( params ) {
		return ( params || [] ).concat( [ param ] );
	} );

	hooks.addFilter( 'woocommerce_admin_report_table', 'wpp/priority-column', function ( table ) {
		if ( ! table || table.endpoint !== 'orders' || ! table.items || ! Array.isArray( table.items.data ) ) {
			return table;
		}

		table.headers = ( table.headers || [] ).concat( [ { label: labels.column, key: field } ] );
		table.rows = ( table.rows || [] ).map( function ( row, index ) {
			var item = table.items.data[ index ] || {};
			var priority = !! item[ field ];
			return row.concat( [
				{
					display: priority ? '⚡ ' + labels.yes : '—',
					value: priority ? labels.yes : labels.no,
				},
			] );
		} );

		return table;
	} );
} )( window.wp && window.wp.hooks, window.wppAnalytics );
