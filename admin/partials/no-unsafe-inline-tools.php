<?php
/**
 * The file is used to render the admin tools tab.
 * It is required by class No_Unsafe_Inline_Admin.
 *
 * @link       https://profiles.wordpress.org/mociofiletto/
 * @since      1.0.0
 * @package    No_unsafe-inline
 * @subpackage No_unsafe-inline/admin
 */

namespace NUNIL\admin\partials;

?>
<form method="post" action="options.php" class="no-unsafe-inline-tools-form">
	<?php
	settings_fields( 'no-unsafe-inline_tools_group' );
	do_settings_sections( 'no-unsafe-inline-tools-page' );
	submit_button();
	?>
</form>

<div id="nunil-spinner-blocks" class="nunil-spinner-blocks hidden"><div class="nunil-spinner-tools">
<div class='nunil-spinner-box-1'></div><div class='nunil-spinner-box-2'></div><div class='nunil-spinner-box-3'></div><div class='nunil-spinner-box-4'></div><div class='nunil-spinner-box-5'></div><div class='nunil-spinner-box-6'></div><div class='nunil-spinner-box-7'></div><div class='nunil-spinner-box-8'></div>
</div></div>
<hr class='nunil-tools-hr'>
<ul class="nunil-tools-wrapper">
	<li class="nunil-tools-box">
		<div class="nunil-tools-button-wrapper no-unsafe-inline-clustering">
			<div class="nunil-tools-button-container">
				<?php
				echo '<form method="post" action="" class="no-unsafe-inline-tools-button-form">';
				submit_button(
					esc_html__( 'Trigger Clustering', 'no-unsafe-inline' ),
					'primary nunil_trigger_clustering',
					'nunil_trigger_clustering',
					true
				);
				wp_nonce_field( 'nunil_trigger_clustering_nonce', 'clustering_nonce' );
				echo '</form>';
				?>
			</div>
			<div class="nunil-tools-button-description">
				<?php
				echo ( esc_html__( 'Clustering scripts is important to machine learning.', 'no-unsafe-inline' ) );
				echo '<br>';
				echo ( esc_html__( 'You should cluster your scripts when you stop capturing new ones.', 'no-unsafe-inline' ) );
				?>
			</div>
		</div>
	</li>
	<li class="nunil-tools-box">
		<div class="nunil-tools-button-wrapper no-unsafe-inline-prune-database">
			<div class="nunil-tools-button-container">
				<?php
				echo '<form method="post" action="" class="no-unsafe-inline-tools-button-form">';
				submit_button(
					esc_html__( 'Prune database', 'no-unsafe-inline' ),
					'secondary nunil_prune_database',
					'nunil_prune_database',
					true
				);
				wp_nonce_field( 'nunil_trigger_prune_database', 'prune_db_nonce' );
				echo '</form>';
				?>
			</div>
			<div class="nunil-tools-button-description">
				<?php
				echo ( esc_html__( 'Prune scripts from the database.', 'no-unsafe-inline' ) );
				echo '<br>';
				echo ( esc_html__( 'This will delete orphaned entries in occurences and reduce scripts numerosity in clusters.', 'no-unsafe-inline' ) );
				?>
			</div>
		</div>
	</li>
	<li class="nunil-tools-box">
		<div class="nunil-tools-button-wrapper no-unsafe-inline-check-page-cache">
			<div class="nunil-tools-button-container">
				<?php
				echo '<form method="post" action="" class="no-unsafe-inline-tools-button-form">';
				submit_button(
					esc_html__( 'Check page cache', 'no-unsafe-inline' ),
					'secondary nunil_check_page_cache',
					'nunil_check_page_cache',
					true
				);
				wp_nonce_field( 'nunil_check_page_cache', 'check_page_cache_nonce' );
				echo '</form>';
				?>
			</div>
			<div class="nunil-tools-button-description">
				<?php
				echo ( esc_html__( 'Request the home page as an anonymous visitor, three times.', 'no-unsafe-inline' ) );
				echo '<br>';
				echo ( esc_html__( 'This checks that the pages served by a page cache, a proxy or a CDN keep the policy.', 'no-unsafe-inline' ) );
				?>
			</div>
		</div>
	</li>
	<li class="nunil-tools-box">
		<div class="nunil-tools-button-wrapper no-unsafe-inline-test-classifier">
			<div class="nunil-tools-button-container">
				<?php
				echo '<form method="post" action="" class="no-unsafe-inline-tools-button-form">';
				submit_button(
					esc_html__( 'Test Classifier', 'no-unsafe-inline' ),
					'secondary nunil_test_classifier',
					'nunil_test_classifier',
					true
				);
				wp_nonce_field( 'nunil_test_classifier_nonce', 'test_clussifier_nonce' );
				echo '</form>';
				?>
			</div>
			<div class="nunil-tools-button-description">
				<?php
				echo ( esc_html__( 'Test the classifier.', 'no-unsafe-inline' ) );
				echo '<br>';
				echo ( esc_html__( 'This is just a classifier test to check machine learning classifier settings.', 'no-unsafe-inline' ) );
				?>
			</div>
		</div>
	</li>
	<li class="nunil-tools-box">
		<div class="nunil-tools-button-wrapper no-unsafe-inline-clean-database">
			<div class="nunil-tools-button-container">
				<?php
				echo '<form method="post" action="" class="no-unsafe-inline-tools-button-form">';
				submit_button(
					esc_html__( 'Clean database', 'no-unsafe-inline' ),
					'secondary nunil_clean_database',
					'nunil_clean_database',
					true
				);
				wp_nonce_field( 'nunil_trigger_clean_database', 'clean_db_nonce' );
				echo '</form>';
				?>
			</div>
			<div class="nunil-tools-button-description">
				<?php
				echo ( esc_html__( 'Clean all scripts from the database.', 'no-unsafe-inline' ) );
				echo '<br>';
				echo ( esc_html__( 'This will not clear your settings and base -src csp rules.', 'no-unsafe-inline' ) );
				?>
			</div>
		</div>
	</li>
	<li class="nunil-tools-box">
		<div class="nunil-tools-support-container">
		<?php
		\NUNIL\Nunil_Admin_Support_Box::render();
		?>
		</div>
	</li>
</ul>
<hr class='nunil-tools-hr'>

<div id="nunil-db-sum-tabs" class="nunil-db-sum-tabs">
	<div class="nav-tab-wrapper nunil-db-sum-tablist" role="tablist">
		<button type="button" role="tab" id="nunil-db-sum-tab-1" class="nav-tab" aria-selected="false" aria-controls="nunil-db-sum-tabs-1" tabindex="0"><?php esc_html_e( 'Total DB Status', 'no-unsafe-inline' ); ?></button>
		<button type="button" role="tab" id="nunil-db-sum-tab-2" class="nav-tab" aria-selected="false" aria-controls="nunil-db-sum-tabs-2" tabindex="-1"><?php esc_html_e( 'External scripts', 'no-unsafe-inline' ); ?></button>
		<button type="button" role="tab" id="nunil-db-sum-tab-3" class="nav-tab" aria-selected="false" aria-controls="nunil-db-sum-tabs-3" tabindex="-1"><?php esc_html_e( 'Inline scripts', 'no-unsafe-inline' ); ?></button>
		<button type="button" role="tab" id="nunil-db-sum-tab-4" class="nav-tab" aria-selected="false" aria-controls="nunil-db-sum-tabs-4" tabindex="-1"><?php esc_html_e( 'Events scripts', 'no-unsafe-inline' ); ?></button>
		<button type="button" role="tab" id="nunil-db-sum-tab-5" class="nav-tab" aria-selected="false" aria-controls="nunil-db-sum-tabs-5" tabindex="-1"><?php esc_html_e( 'Operations Report', 'no-unsafe-inline' ); ?></button>
	</div>
	<div id="nunil-db-sum-tabs-1" class="nunil-db-sum-tabpanel" role="tabpanel" aria-labelledby="nunil-db-sum-tab-1" hidden>
		<div id="nunil_nunil_db_summary_container" class="nunil_nunil_db_summary_container">
		<?php
		$nunil_allowed_html = array(
			'table' => array(
				'class' => true,
			),
			'tr'    => array(),
			'td'    => array(
				'data-th' => true,
			),
			'th'    => array(),
			'tbody' => array(
				'id' => true,
			),
		);
		echo wp_kses( \NUNIL\admin\No_Unsafe_Inline_Admin::output_summary_tables(), $nunil_allowed_html );
		?>
		</div>
	</div>
	<div id="nunil-db-sum-tabs-2" class="nunil-db-sum-tabpanel" role="tabpanel" aria-labelledby="nunil-db-sum-tab-2" hidden>
		<div id="nunil_summary_external_table_container" class="nunil_summary_external_table_container">
		<?php echo wp_kses( \NUNIL\admin\No_Unsafe_Inline_Admin::output_summary_external_table(), $nunil_allowed_html ); ?>
		</div>
	</div>
	<div id="nunil-db-sum-tabs-3" class="nunil-db-sum-tabpanel" role="tabpanel" aria-labelledby="nunil-db-sum-tab-3" hidden>
		<div id="nunil_summary_inline_table_container" class="nunil_summary_inline_table_container">
		<?php echo wp_kses( \NUNIL\admin\No_Unsafe_Inline_Admin::output_summary_inline_table(), $nunil_allowed_html ); ?>
		</div>
	</div>
	<div id="nunil-db-sum-tabs-4" class="nunil-db-sum-tabpanel" role="tabpanel" aria-labelledby="nunil-db-sum-tab-4" hidden>
		<div id="nunil_summary_eventhandlers_table_container" class="nunil_summary_eventhandlers_table_container">
		<?php echo wp_kses( \NUNIL\admin\No_Unsafe_Inline_Admin::output_summary_eventhandlers_table(), $nunil_allowed_html ); ?>
		</div>
	</div>
	<div id="nunil-db-sum-tabs-5" class="nunil-db-sum-tabpanel nunil-db-sum-tabs-5" role="tabpanel" aria-labelledby="nunil-db-sum-tab-5" hidden>
		<div id="nunil_tools_operation_report_container" class="nunil_tools_operation_report_container">
			<p class="nunil_tools_operation_report_title"><?php printf( esc_html__( 'Operations performed in this section', 'no-unsafe-inline' ) ); ?></p>
			<div id="nunil_tools_operation_report" class="nunil_tools_operation_report">
			</div>
			<div id="nunil_tools_operation_report_buttons" class="nunil_tools_operation_report_buttons">
				<button id="nunil_tools_operation_report_button_clipboard" class="nunil-btn nunil-tooltip nunil_tools_operation_report_button_clipboard" aria-label="<?php printf( esc_attr__( 'Copy report to clipboard', 'no-unsafe-inline' ) ); ?>" data-notification="<?php printf( esc_attr__( 'Copied to clipboard', 'no-unsafe-inline' ) ); ?>">
					<span class="dashicons dashicons-clipboard"> </span>
				</button>
				<button id="nunil_tools_operation_report_button_clear" class="nunil-btn nunil-tooltip nunil_tools_operation_report_button_clear" aria-label="<?php printf( esc_attr__( 'Clear report content', 'no-unsafe-inline' ) ); ?>" aria-haspopup="dialog" data-notification="<?php printf( esc_attr__( 'Content cleared', 'no-unsafe-inline' ) ); ?>">
					<span class="dashicons dashicons-trash"> </span>
				</button>
			</div>
			<dialog id="nunil_tools_operation_report_dialog" class="nunil-tools-dialog">
				<form method="dialog">
					<p><?php esc_html_e( 'Clear report content?', 'no-unsafe-inline' ); ?></p>
					<div class="nunil-tools-dialog-buttons">
						<button type="submit" value="cancel" class="button" autofocus><?php esc_html_e( 'Cancel', 'no-unsafe-inline' ); ?></button>
						<button type="submit" value="ok" class="button button-primary"><?php esc_html_e( 'OK', 'no-unsafe-inline' ); ?></button>
					</div>
				</form>
			</dialog>
		</div>
	</div>
</div>
