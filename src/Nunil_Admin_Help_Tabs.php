<?php
/**
 * Admin help tabs.
 *
 * Class used to add help tabs on the screen
 *
 * @package No_unsafe-inline
 * @link    https://wordpress.org/plugins/no-unsafe-inline/
 * @since   1.0.0
 */

namespace NUNIL;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class used to write help tabs content.
 *
 * @package No_unsafe-inline
 * @since   1.0.0
 */
class Nunil_Admin_Help_Tabs {

	/**
	 * Object containing the screen in admin
	 *
	 * @var \WP_Screen
	 */
	private $screen;

	/**
	 * Class constructor
	 *
	 * Ses the screen to value passed
	 *
	 * @since 1.0.0
	 * @access public
	 * @param \WP_Screen $screen The current screen object.
	 * @return void
	 */
	public function __construct( \WP_Screen $screen ) {
		$this->screen = $screen;
	}

	/**
	 * Sets help tab based on type
	 *
	 * @since 1.0.0
	 * @access public
	 * @param string $type A string related to the tab selected in the admin page.
	 * @return void
	 */
	public function set_help_tabs( $type ): void {
		switch ( $type ) {
			case 'nunil-tools':
				$this->screen->add_help_tab(
					array(
						'id'      => 'nunil-tools-overview',
						'title'   => __( 'Overview', 'no-unsafe-inline' ),
						'content' => $this->content( 'nunil-tools-overview' ),
					)
				);

				$this->screen->add_help_tab(
					array(
						'id'      => 'nunil-tools-capture',
						'title'   => __( 'Enable tag capture', 'no-unsafe-inline' ),
						'content' => $this->content( 'nunil-tools-capture' ),
					)
				);

				$this->screen->add_help_tab(
					array(
						'id'      => 'nunil-tools-clustering',
						'title'   => __( 'Clustering', 'no-unsafe-inline' ),
						'content' => $this->content( 'nunil-tools-clustering' ),
					)
				);

				$this->screen->add_help_tab(
					array(
						'id'      => 'nunil-tools-test-policy',
						'title'   => __( 'Test current csp policy', 'no-unsafe-inline' ),
						'content' => $this->content( 'nunil-tools-test-policy' ),
					)
				);

				$this->screen->add_help_tab(
					array(
						'id'      => 'nunil-tools-enable-protection',
						'title'   => __( 'Enable csp protection', 'no-unsafe-inline' ),
						'content' => $this->content( 'nunil-tools-enable-protection' ),
					)
				);

				$this->screen->add_help_tab(
					array(
						'id'      => 'nunil-tools-clean-database',
						'title'   => __( 'Clean database', 'no-unsafe-inline' ),
						'content' => $this->content( 'nunil-tools-clean-database' ),
					)
				);

				break;

			case 'base-rule':
				$this->screen->add_help_tab(
					array(
						'id'      => 'nunil-base-rule',
						'title'   => __( 'Base sources for CSP', 'no-unsafe-inline' ),
						'content' => $this->content( 'nunil-base-rule' ),
					)
				);

				break;

			case 'external':
				$this->screen->add_help_tab(
					array(
						'id'      => 'nunil-external-main',
						'title'   => __( 'External scripts and styles', 'no-unsafe-inline' ),
						'content' => $this->content( 'nunil-external-main' ),
					)
				);

				$this->screen->add_help_tab(
					array(
						'id'      => 'nunil-external-whitelist',
						'title'   => __( 'Whitelist/Blacklist', 'no-unsafe-inline' ),
						'content' => $this->content( 'nunil-external-whitelist' ),
					)
				);

				$this->screen->add_help_tab(
					array(
						'id'      => 'nunil-external-hash',
						'title'   => __( 'Hash/Rehash', 'no-unsafe-inline' ),
						'content' => $this->content( 'nunil-external-hash' ),
					)
				);
				$this->screen->add_help_tab(
					array(
						'id'      => 'nunil-external-delete',
						'title'   => __( 'Delete', 'no-unsafe-inline' ),
						'content' => $this->content( 'nunil-external-delete' ),
					)
				);

				break;

			case 'inline':
				$this->screen->add_help_tab(
					array(
						'id'      => 'nunil-inline-main',
						'title'   => __( 'Inline scripts and internal and inline styles', 'no-unsafe-inline' ),
						'content' => $this->content( 'nunil-inline-main' ),
					)
				);
				$this->screen->add_help_tab(
					array(
						'id'      => 'nunil-inline-uncluster',
						'title'   => __( 'Uncluster', 'no-unsafe-inline' ),
						'content' => $this->content( 'nunil-inline-uncluster' ),
					)
				);
				$this->screen->add_help_tab(
					array(
						'id'      => 'nunil-inline-whitelist',
						'title'   => __( 'Whitelist/Blacklist', 'no-unsafe-inline' ),
						'content' => $this->content( 'nunil-inline-whitelist' ),
					)
				);
				$this->screen->add_help_tab(
					array(
						'id'      => 'nunil-inline-delete',
						'title'   => __( 'Delete', 'no-unsafe-inline' ),
						'content' => $this->content( 'nunil-inline-delete' ),
					)
				);

				break;

			case 'events':
				$this->screen->add_help_tab(
					array(
						'id'      => 'nunil-events-main',
						'title'   => __( 'Event handlers', 'no-unsafe-inline' ),
						'content' => $this->content( 'nunil-events-main' ),
					)
				);
				$this->screen->add_help_tab(
					array(
						'id'      => 'nunil-events-uncluster',
						'title'   => __( 'Uncluster', 'no-unsafe-inline' ),
						'content' => $this->content( 'nunil-events-uncluster' ),
					)
				);
				$this->screen->add_help_tab(
					array(
						'id'      => 'nunil-events-whitelist',
						'title'   => __( 'Whitelist/Blacklist', 'no-unsafe-inline' ),
						'content' => $this->content( 'nunil-events-whitelist' ),
					)
				);
				$this->screen->add_help_tab(
					array(
						'id'      => 'nunil-events-delete',
						'title'   => __( 'Delete', 'no-unsafe-inline' ),
						'content' => $this->content( 'nunil-events-delete' ),
					)
				);

				break;

			case 'logs':
				$this->screen->add_help_tab(
					array(
						'id'      => 'nunil-logs-table',
						'title'   => __( 'Logs', 'no-unsafe-inline' ),
						'content' => $this->content( 'nunil-logs-table' ),
					)
				);

				break;

			case 'settings':
				$this->screen->add_help_tab(
					array(
						'id'      => 'nunil-settings-main',
						'title'   => __( 'Plugin options', 'no-unsafe-inline' ),
						'content' => $this->content( 'nunil-settings-main' ),
					)
				);

				$this->screen->add_help_tab(
					array(
						'id'      => 'nunil-fetch-directives',
						'title'   => __( 'CSP directives managed', 'no-unsafe-inline' ),
						'content' => $this->content( 'nunil-directives-managed' ),
					)
				);

				$this->screen->add_help_tab(
					array(
						'id'      => 'nunil-external-sources',
						'title'   => __( 'External source identification', 'no-unsafe-inline' ),
						'content' => $this->content( 'nunil-external-sources' ),
					)
				);

				$this->screen->add_help_tab(
					array(
						'id'      => 'nunil-external-sources-base',
						'title'   => "\u{21B3}" . __( 'External source base identification', 'no-unsafe-inline' ),
						'content' => $this->content( 'nunil-external-sources-base' ),
					)
				);

				$this->screen->add_help_tab(
					array(
						'id'      => 'nunil-external-source-mode',
						'title'   => "\u{21B3}" . __( 'External source csp mode', 'no-unsafe-inline' ),
						'content' => $this->content( 'nunil-external-source-mode' ),
					)
				);

				$this->screen->add_help_tab(
					array(
						'id'      => 'nunil-external-hash-algos',
						'title'   => "\u{21B3}" . __( 'SHA algos for hashes.', 'no-unsafe-inline' ),
						'content' => $this->content( 'nunil-external-hash-algos' ),
					)
				);

				$this->screen->add_help_tab(
					array(
						'id'      => 'nunil-use-sri',
						'title'   => "\u{21B3}" . __( 'Use Subresource Integrity', 'no-unsafe-inline' ),
						'content' => $this->content( 'nunil-use-sri' ),
					)
				);

				$this->screen->add_help_tab(
					array(
						'id'      => 'nunil-inline-script-mode',
						'title'   => __( 'Inline script mode', 'no-unsafe-inline' ),
						'content' => $this->content( 'nunil-inline-script-mode' ),
					)
				);

				$this->screen->add_help_tab(
					array(
						'id'      => 'nunil-misc',
						'title'   => __( 'Misc options', 'no-unsafe-inline' ),
						'content' => $this->content( 'nunil-misc' ),
					)
				);

				$this->screen->add_help_tab(
					array(
						'id'      => 'nunil-violations-report',
						'title'   => __( 'Violations report', 'no-unsafe-inline' ),
						'content' => $this->content( 'nunil-violations-report' ),
					)
				);

				$this->screen->add_help_tab(
					array(
						'id'      => 'nunil-logs',
						'title'   => __( 'Plugin Logs', 'no-unsafe-inline' ),
						'content' => $this->content( 'nunil-logs' ),
					)
				);

				$this->screen->add_help_tab(
					array(
						'id'      => 'nunil-deactivation',
						'title'   => __( 'Deactivation', 'no-unsafe-inline' ),
						'content' => $this->content( 'nunil-deactivation' ),
					)
				);

				break;
		}

		$this->sidebar();
	}

	/**
	 * Sets help tab based on type
	 *
	 * @since 1.0.0
	 * @access private
	 * @param string $name A string related to single help voice.
	 * @return string
	 */
	private function content( $name ) {
		$content                     = array();
		$content['nunil-logs-table'] = '<p>'
			. esc_html__( 'The log lists the messages of the plugin, newest first, and can be filtered by date and by level.', 'no-unsafe-inline' )
			. '</p><p>'
			. sprintf(
				// translators: %1$s and %2$s are option names, %3$s, %4$s and %5$s are option values.
				esc_html__( 'Which messages are recorded, and where, is set in Settings → Log options: %1$s (only messages of this level or higher) and %2$s (%3$s writes them here; %4$s writes them to the PHP error log, and nothing appears in this table).', 'no-unsafe-inline' ),
				'<i>log_level</i>',
				'<i>log_driver</i>',
				'<i>db</i>',
				'<i>errorlog</i>'
			)
			. '</p><p>'
			. sprintf(
				// translators: %1$s and %2$s are levels of the log.
				esc_html__( 'With the level %1$s the messages can contain the content of inline scripts and the URLs of the pages: use it only to look into a problem, then go back to %2$s.', 'no-unsafe-inline' ),
				'<i>debug</i>',
				'<i>error</i>'
			)
			. '</p>';
		$content['nunil-tools-overview'] = '<p>'
			. esc_html__( 'Welcome to the main page of the no-unsafe-inline plugin.', 'no-unsafe-inline' ) . '<br>'
			. esc_html__( 'This plugin helps you create a restrictive content security policy without having to use the \'unsafe-inline\' keyword. To achieve this result, the plugin uses Machine Learning techniques that you can govern from this page.', 'no-unsafe-inline' ) . '<br>'
			. '</p>'
			. '<p><b>'
			. esc_html__( 'The steps you are supposed to do are the following.', 'no-unsafe-inline' )
			. '</b>'
			. '<ol>'
			. '<li>' . esc_html__( 'Activate the capture of the tags and use your site by visiting all the pages or making them visits from your users for a long time long period based on the use of your site (hours or days).', 'no-unsafe-inline' ) . '</li>'
			. '<li>' . esc_html__( 'Perform the data clustering in the database.', 'no-unsafe-inline' ) . '</li>'
			. '<li>' . esc_html__( 'Visit the page related to the base rules and include in the CSP directives the desired values ​​(help you with the table at the bottom of the page).', 'no-unsafe-inline' ) . '</li>'
			. '<li>' . esc_html__( 'Visit the pages related to external scripts, inline scripts and scripts invoked by event handlers and authorize the execution of all the legitimate scripts present on the pages of your site.', 'no-unsafe-inline' ) . '</li>'
			. '<li>' . esc_html__( 'Leaving the tag capture active, activate the policy test (at this stage the plugin will generate some violations of the temporary policy used to record additional values to be included in the directives of your "content security policy").', 'no-unsafe-inline' ) . '</li>'
			. '<li>' . esc_html__( 'After visiting again your site pages, disable the capture of the tags and repeat the previous steps 2, 3 and 4.', 'no-unsafe-inline' ) . '</li>'
			. '<li>' . esc_html__( 'Enable site protection.', 'no-unsafe-inline' ) . '</li>'
			. '</ol>'
			. '</p>'
			. '<p><b>'
			. esc_html__( 'N.B. When you update plugins or themes, if something doesn\'t work properly on your site pages, temporarily deactivate the protection and repeat steps 1 to 7.', 'no-unsafe-inline' )
			. '</b></p>';

		$content['nunil-tools-capture']    = '<p>'
			. esc_html__( 'By enabling the option to capture tags, the pages of your site will be processed before being sent to the browser and the inline scripts and styles and the external resources they load (scripts, style sheets, images, fonts, media, frames, form destinations and the other sources of the enabled directives) are extracted from the pages.', 'no-unsafe-inline' )
			. '</p>'
			. '<p>'
			. esc_html__( 'During this phase, the server will have to withstand a higher than normal workload and the use of the site may be slowed down.', 'no-unsafe-inline' )
			. '</p>'
			. '<p>'
			. esc_html__( 'Tag capture is necessary to take place over an extended period (hours or days, depending on how often your site is viewed) because some scripts are dynamically generated with time-related variables, and in order to instruct the classifier, you need to have a sufficient number of examples.', 'no-unsafe-inline' )
			. '</p>'
			. '<p>'
			. esc_html__( 'It is also important that during this phase all the pages of the site are visited (even in the administration area, if you intend to protect this part of the site as well).', 'no-unsafe-inline' )
			. '</p>';
		$content['nunil-tools-clustering'] = '<p>'
			. esc_html__( 'Clustering is an operation used to classify the scripts extracted from your site into groups.', 'no-unsafe-inline' ) . '<br>'
			. esc_html__( 'This operation is done both for inline scripts and inline styles and for those contained in html tag event handlers (onclick, onmouseover, etc ...)', 'no-unsafe-inline' )
			. '</p>'
			. '<p>'
			. esc_html__( 'The button "Test classifier" classifies again the samples of the database with the trained models and shows, for each model, how many are put in their own cluster. The samples are the same used to train the models, so the result is optimistic: it shows whether the clusters are coherent, not how new contents will be classified.', 'no-unsafe-inline' )
			. '</p>'
			. '<p>'
			. esc_html__( 'For more information on clustering you can visit these pages:', 'no-unsafe-inline' ) . '<br>'
			. sprintf(
				'%s DBSCAN - RubixML - Machine Learning library for PHP %s',
				'<a href="https://docs.rubixml.com/2.0/clusterers/dbscan.html" target="_blank" rel="noopener noreferrer">',
				'</a>'
			) . '<br>'
			. sprintf(
				'%s What is Clustering? &nbsp;|&nbsp; Clustering in Machine Learning &nbsp;|&nbsp; Google Developers %s',
				'<a href="https://developers.google.com/machine-learning/clustering/overview" target="_blank" rel="noopener noreferrer">',
				'</a>'
			) . '<br>'
			. '</p>'
			. '<p>'
			. sprintf(
				// translators: %1$s is the link opening tag; %2$s is the link closing tag.
				esc_html__( 'no-unsafe-inline uses %1$sDBSCAN%2$s as a clustering algorithm performed on local-sensitive hashes.', 'no-unsafe-inline' ),
				'<a href="https://wikipedia.org/wiki/DBSCAN" target="_blank" rel="noopener noreferrer"><b>',
				'</b></a>'
			) . '<br>'
			. sprintf(
				// translators: %1$s is the link opening tag; %2$s is the link closing tag.
				esc_html__( 'The hashing algorithm used is %1$snilsimsa%2$s.', 'no-unsafe-inline' ),
				'<a href="https://wikipedia.org/wiki/Nilsimsa_Hash" target="_blank" rel="noopener noreferrer"><b>',
				'</b></a>'
			) . '<br>'
			. sprintf(
				// translators: %1$s is the link opening tag; %2$s is the link closing tag.
				esc_html__( 'The distance measurement is %1$sHamming distance%2$s.', 'no-unsafe-inline' ),
				'<a href="https://wikipedia.org/wiki/Hamming_distance" target="_blank" rel="noopener noreferrer"><b>',
				'</b></a>'
			) . '<br>'
			. '</p>'
			. '<p><b>'
			. esc_html__( 'To cluster your data, click the "Trigger Clustering" button', 'no-unsafe-inline' )
			. '</b></p>'
			. '<p><b>'
			. esc_html__( 'When clustering, all scripts and styles placed in a group containing a whitelisted script or style will automatically be marked as whitelisted.', 'no-unsafe-inline' )
			. '</b></p>'
			. '<p><b>'
			. esc_html__( 'The clustering procedure can consume a lot of computational resources on your server and can take several minutes.', 'no-unsafe-inline' )
			. '</b></p>';
		$content['nunil-tools-test-policy']       = '<p>'
			. esc_html__( 'By enabling the "Content Security Policy" test you will be able to check your settings in the developer console of your browser.', 'no-unsafe-inline' )
			. '</p><p>'
			. esc_html__( 'In addition, during the test, additional information is captured in the database to help refine your "Content Security Policy".', 'no-unsafe-inline' )
			. '</p><p>'
			. esc_html__( 'The test policy is sent as Content-Security-Policy-Report-Only: the browsers report the violations but block nothing, so during the test the scripts injected in the pages run. Do not leave the test enabled on a site that is not trusted.', 'no-unsafe-inline' )
			. '</p><p>'
			. esc_html__( 'The plugin writes the pages again after adding nonces and hashes. On the pages with MathML (<math>) it checks that writing them has not made active any content that the browsers see as text in the page generated by WordPress (mutation XSS): if it has, that content is removed from the page (if it cannot be removed, the page is sent as it came, without nonces) and the error is logged. The filter no_unsafe_inline_check_output can enable the check on every page or disable it.', 'no-unsafe-inline' )
			. '</p>';
		$content['nunil-tools-enable-protection'] = '<p>'
			. esc_html__( 'By enabling the protection, your "Content Security Policy" will be used by WordPress in the pages of the site.', 'no-unsafe-inline' )
			. '</p>'
			. '<p>'
			. esc_html__( 'The "Content Security Policy" is sent via the HTTP headers and is defined according to the plugin settings (see the "Settings" tab).', 'no-unsafe-inline' )
			. '</p>'
			. '<p>'
			. esc_html__( 'When the protection is enabled, if you have NOT set the option to use \'unsafe-hash\', the scripts launched by the events present in the tags are transferred to a script created when the page is generated and the styles present in the html tags transferred to a inline style sheet.', 'no-unsafe-inline' )
			. '</p>'
			. '<p>'
			. esc_html__( 'Furthermore, with the option enabled, the dynamic scripts present in the page are compared with those present in the database and if the classifier recognizes them as classifiable in an authorized cluster, they are authorized in the sent policy and inserted into the database.', 'no-unsafe-inline' )
			. '</p>';
		$content['nunil-tools-clean-database']    = '<p>'
			. esc_html__( 'If you have updated many plugins, changed themes, or upgraded your WordPress version, you may want to delete all data in the database and restart the capture process.', 'no-unsafe-inline' )
			. '</p>'
			. '<p>'
			. esc_html__( 'The procedure will not:', 'no-unsafe-inline' ) . '<ul>'
			. '<li>' . esc_html__( 'remove your options;', 'no-unsafe-inline' ) . '</li>'
			. '<li>' . esc_html__( 'delete the origins and keywords entered in the "Base -src" tab;', 'no-unsafe-inline' ) . '</li>'
			. '<li>' . esc_html__( 'delete plugin logs.', 'no-unsafe-inline' ) . '</li>'
			. '</ul>'
			. '</p>';
		$content['nunil-base-rule']               = '<p>'
			. esc_html__( 'From this page you can add <host-source>, <scheme-source> and keywords that will be used in the CSP directives in all protected pages of your site.', 'no-unsafe-inline' )
			. '</p>'
			. '<p>'
			. esc_html__( 'Adding sources or keywords here is equivalent to inserting a CSP policy in the .htacces file or in the configuration file of your web server.', 'no-unsafe-inline' )
			. '</p>'
			. '<p>'
			. esc_html__( 'For each CSP directive there is a link to the "Content Security Policy Level 3" specification section which I invite you to consult if in doubt.', 'no-unsafe-inline' )
			. '</p>'
			. '<p>'
			. esc_html__( 'In the table at the bottom of the page you will find some suggested sources which, if included in your CSP policy, would authorize the external resources captured while viewing the pages of your site (for every enabled directive: scripts, styles, images, frames, form destinations and so on); selecting the records of the table, these sources will be respectively inserted and removed from the corresponding directives.', 'no-unsafe-inline' )
			. '<br>'
			. esc_html__( 'The format of the sources is determined by the "External hosts identification" option which, however, does not limit the ability to manually insert elements in directives not listed in the table.', 'no-unsafe-inline' )
			. '<p>'
			. esc_html__( 'Avoid adding unsafe directives like \'unsafe-hashes\' and \'unsafe-inline\'.', 'no-unsafe-inline' )
			. '<br>'
			. esc_html__( 'If some scripts on your site use the eval() function you will be prompted to insert \'unsafe-eval\' in the table. This is not safe, but in order to get rid of this keyword without impacting the functionality of the site it is necessary to rewrite the code that uses this function.', 'no-unsafe-inline' )
			. '</p>'
			. '<p>'
			. esc_html__( 'Do not use the \'strict-dynamic\' and \'report-sample\' keywords which are directly managed by the plugin.', 'no-unsafe-inline' )
			. '<br>'
			. esc_html__( 'Do not enter hashes for inline scripts and styles, which are managed directly by the plugin.', 'no-unsafe-inline' )
			. '<br>'
			. esc_html__( 'A directive with the base rule \'none\' blocks everything: the plugin adds nothing to it (no nonces, hashes or \'strict-dynamic\'), also for the whitelisted elements.', 'no-unsafe-inline' )
			. '<br>'
			. esc_html__( 'The sources are separated by spaces and go as they are in the policy: when saving, the sources with ; or , (that would end the directive or the policy) or with characters that are not visible ASCII are removed. Write hosts with letters that are not ASCII in punycode.', 'no-unsafe-inline' )
			. '</p>'
			. '<p>'
			. esc_html__( 'When the base rules are saved, the sources that have no effect in their directive are pointed out: nonces, hashes, \'unsafe-inline\', \'unsafe-hashes\' and \'report-sample\' act only in script-src, style-src and default-src; \'unsafe-eval\', \'wasm-unsafe-eval\' and \'strict-dynamic\' only in script-src and default-src; \'none\' is ignored with other sources. They are kept as written.', 'no-unsafe-inline' )
			. '</p>'
			. '<p>'
			. esc_html__( 'The second field of each directive holds the sources added only in the admin area (is_admin()), after those of the base rule, which they replace when it is \'none\'. Put there what only the admin pages need, so that the public pages do not allow it: for example \'unsafe-eval\' in script-src for wp.template (the media library), or the hosts of the examples shown in the previews of the block editor. wp-login.php, the REST API and the preview of the Customizer follow the base rules of the public pages.', 'no-unsafe-inline' )
			. '<br>'
			. esc_html__( 'The column "seen in pages" of the table tells where the sources were captured: public pages, admin pages or both (recorded by the capture for every external source since 1.4.0; the documents created by scripts, as the previews of the block editor, count as admin pages; "not recorded" for sources captured before 1.4.0 that have not been seen again, apart from scripts and stylesheets, whose pages come from their occurrences). The sources known only from the violation reports (for example the scheme sources, or the hosts of the previews of the block editor) are not updated any more once the base rules allow them: the browsers no longer report them. Ticking a source seen only in admin pages adds it to the field of the admin area, the others to the base rule.', 'no-unsafe-inline' )
			. '</p>'
			. '<p>'
			. esc_html__( 'We cannot detect every needed source for all active directives, so if you have known sources you need (for worker-src connect-src frame-ancestors etc..) please add them here manually.', 'no-unsafe-inline' )
			. '<br>'
			. esc_html__( 'For connect-src, the pages only show the URLs in the ping attribute of links and the resources preloaded with <link rel="preload" as="fetch">: the requests made by scripts (fetch, XMLHttpRequest, WebSocket) are found only by the violation reports, while the test policy is active.', 'no-unsafe-inline' )
			. '</p>'
			. '<p><b>'
			. esc_html__( 'Remember to save your settings before exiting this tab.', 'no-unsafe-inline' )
			. '</b></p>';
		$content['nunil-external-main']           = '<p>'
			. esc_html__( 'In the table on this page you can view all the scripts and styles inserted in your site as files external to the html page.', 'no-unsafe-inline' )
			. '<br>'
			. esc_html__( 'The table also lists the other external resources found in your pages for the enabled directives: images (also the poster of videos), fonts, media, frames, objects, preloaded and prefetched resources, form destinations (form-action), the base URL (base-uri), the URLs pinged by links and the pages prefetched or prerendered without a type (connect-src: since prefetch-src has been removed from CSP3, browsers allow a prefetch if any directive allows its URL, and whitelisting it in connect-src also allows the scripts of the page to connect to it). The tag "v-capt" marks the resources found by the violation reports.', 'no-unsafe-inline' )
			. '</p>'
			. '<p>'
			. esc_html__( 'The table shows the CSP directive used to authorize the execution of the script or the insertion of the style, the html tag used for this purpose in your pages, the URI of the resource (including the query) with which it is inserted in yours pages, if and which SHA hashes have been calculated on the resource and if the resource is included in the whitelist of those authorized by you or not.', 'no-unsafe-inline' )
			. '</p>';
		$content['nunil-external-whitelist']      = '<p>'
			. esc_html__( 'To authorize external scripts (or styles) you must explicitly whitelist them (using the link present in each line in the corresponding column, or selecting the scripts and using the selection and the massive operations button).', 'no-unsafe-inline' ) . '<br>'
			. esc_html__( 'Scripts and styles already whitelisted can be excluded by using the corresponding link or massive action in the same way.', 'no-unsafe-inline' )
			. '</p>'
			. '<p>'
			. esc_html__( 'If the options for using SRI are set, only the hashes of authorized scripts and styles will be dynamically inserted in your CSP policy.', 'no-unsafe-inline' )
			. '</p>'
			. '<p>'
			. esc_html__( 'Some services do not support Subresource Integrity, because the content of their files changes without a change of address (by default Google Fonts, Adobe Fonts, Font Awesome Kits, Google Tag Manager and Analytics, reCAPTCHA, Google Maps, Stripe.js, the PayPal SDK, Cookiebot and CookiePro; the list can be changed with the filter no_unsafe_inline_not_sri_sources, compared with the host of the address). Their scripts and style sheets receive no integrity attribute, and their hashes are not added to the policy: in nonce mode the scripts receive the nonce; in hash mode they are allowed only by their host in the base rules, and with \'strict-dynamic\' (which makes the browsers ignore the hosts) a script of these services cannot be allowed at all. With these services use the nonces for the external scripts, or the hash mode without \'strict-dynamic\' and their host in the base rule of script-src.', 'no-unsafe-inline' )
			. '</p>'
			. '<p>'
			. esc_html__( 'If the browser supports CSP3, the presence of the hashes will cause the browser to ignore the <host-source> entered in base-src (necessary for backwards compatibility with browsers that do not support CSP3).', 'no-unsafe-inline' )
			. '</p>'
			. '<p>'
			. esc_html__( 'The whitelist is used for the hashes and the Subresource Integrity of external scripts and style sheets. Resources of the other directives (images, frames, form destinations etc.) are allowed by the sources set in the "Base rules" tab, where the table at the bottom of the page suggests them.', 'no-unsafe-inline' )
			. '</p>';
		$content['nunil-external-hash']           = '<p>'
			. esc_html__( 'Content Security Policy Level 3 requires browsers to use Subresource Integrity (SRI) for external styles and scripts.', 'no-unsafe-inline' )
			. '</p>'
			. '<p>'
			. esc_html__( 'From CSP3 Specs:', 'no-unsafe-inline' )
			. '</p>'
			. '<p><i>'
			. esc_html__( 'In [CSP2], hash source expressions could only match inlined script, but now that Subresource Integrity [SRI] is widely deployed, we can expand the scope to enable externalized JavaScript as well.', 'no-unsafe-inline' )
			. '</i></p>'
			. '<p><i>'
			. esc_html__( 'If multiple sets of integrity metadata are specified for a script, the request will match a policy’s hash-sources if and only if each item in a script\'s integrity metadata matches the policy.', 'no-unsafe-inline' )
			. '</i></p>'
			. '</p>'
			. esc_html__( 'When a script or external style is found and inserted into the database, the SHA hashes for this resource are calculated.', 'no-unsafe-inline' )
			. '</p>'
			. '<p>'
			. esc_html__( 'In case the resource has been modified you can perform the hash calculation again.', 'no-unsafe-inline' ) . '<br>'
			. esc_html__( 'If the hashes could not be calculated at the time the resource was discovered, you can use the link or massive action to calculate them.', 'no-unsafe-inline' )
			. '</p>'
			. '<p>'
			. esc_html__( 'The scripts added by the scripts of your pages, not present in the HTML, are found by the violation reports (tag "v-capt"). Their hashes are not calculated when a report arrives, because anyone can send reports while the capture is enabled: calculate them with the Hash action, after checking the address. In hash mode without \'strict-dynamic\', these scripts are allowed by their hash and by the integrity attribute that no-unsafe-inline-fix-style.js (option fix_setattribute_style) sets when they are added, only if they are whitelisted, have their hashes and were reported in the same page; otherwise they are allowed only by the base rules of script-src. With \'strict-dynamic\' they are allowed because they are added by allowed scripts; with nonces they receive the nonce.', 'no-unsafe-inline' )
			. '</p>';
		$content['nunil-external-delete']         = '<p>'
			. esc_html__( 'You can delete an external resource from your database using the link in each row of the "Resource" column or the commands for bulk action.', 'no-unsafe-inline' )
			. '</p>';
		$content['nunil-inline-main']             = '<p>'
			. esc_html__( 'In the table on this page, you can view all the inline scripts, internal styles and inline styles present in your site\'s pages.', 'no-unsafe-inline' )
			. '</p>'
			. '<p><ul>'
			. '<li>'
			. esc_html__( 'Inline styles are applied directly to an element in your HTML code. They use the style attribute, followed by regular CSS properties.', 'no-unsafe-inline' ) . '<br>'
			. esc_html__( 'For example:', 'no-unsafe-inline' ) . '<br>'
			. '<code>'
			. htmlentities( '<h1 style="color:red;margin-left:20px;">Today\'s Update</h1>' )
			. '</code>'
			. '</li>'
			. '<li>'
			. esc_html__( 'Rather than linking an external .css file, HTML files with an internal stylesheet include a set of rules in their head section. CSS rules are wrapped in <style> tags, like this:', 'no-unsafe-inline' ) . '<br>'
			. '<code>'
			. htmlentities( '<style type="text/css">' ) . '<br>'
			. htmlentities( 'h1 {' ) . '<br>'
			. htmlentities( '	color:#fff' ) . '<br>'
			. htmlentities( '	margin-left: 20px;' ) . '<br>'
			. htmlentities( '}' ) . '<br>'
			. htmlentities( '<style' )
			. '</code>'
			. '</li>'
			. '</ul></p>'
			. '<p>'
			. esc_html__( 'In the "Script" column, you can see the script or style detected in the pages of your site.', 'no-unsafe-inline' ) . '<br>'
			. esc_html__( 'The <script> elements that browsers do not run are not captured: their type is not JavaScript, module, importmap or speculationrules (for example application/ld+json or text/template), so they hold data and the CSP does not apply to them. Data blocks captured by versions of the plugin before 1.3.1 can be deleted.', 'no-unsafe-inline' ) . '<br>'
			. esc_html__( 'By examining its contents, you can make certain it is a legitimate script or style and not code injected by an attacker when the capture option is on.', 'no-unsafe-inline' ) . '</strong>'
			. '</p>'
			. '<p>'
			. esc_html__( 'Inline styles are authorized by injecting in your pages an internal stylesheet created on the fly by the plugin and that only includes inline styles whitelisted through this tab.', 'no-unsafe-inline' ) . '</strong><br>'
			. esc_html__( 'The stylesheet applies them from the first rendering of the page; then a script injected at the end of the page sets them back as the inline styles of the elements, so that they win over the rules of the theme as the style attributes do, and the scripts of the page can read and change them. Without JavaScript, the rules of the theme with an id selector or !important can win over these styles.', 'no-unsafe-inline' )
			. '</p>'
			. '<p>'
			. esc_html__( 'The table shows the CSP directive used to authorize the execution of the script or the insertion of the style and the HTML tag used to insert the inline stuff.', 'no-unsafe-inline' )
			. '</p>'
			. '<p>'
			. esc_html__( 'The tag "v-capt" marks the short contents (under 40 characters) found by the violation reports. Anyone can send reports to your site while the capture is enabled: these rows are not used to classify the contents of your pages and are not grouped in clusters until you whitelist them, and they are whitelisted one by one.', 'no-unsafe-inline' )
			. '</p>'
			. '<p><strong>'
			. esc_html__( 'Cluster:', 'no-unsafe-inline' )
			. '</strong></br>'
			. esc_html__( 'The name of the cluster to which the script is assigned is displayed in the "Cluster" column.', 'no-unsafe-inline' ) . '<br>'
			. esc_html__( 'This name is generated randomly when the database data is processed by the clustering procedure. The name is not important, but if the column shows \'Unclustered\' it means that the script or style has not been grouped with others like it.', 'no-unsafe-inline' ) . '<br><b>'
			. esc_html__( 'We aim to cluster together scripts generated by the same backend code.', 'no-unsafe-inline' ) . '</b><br>'
			. esc_html__( 'The "Cl.\'s Numerosity" column indicates the number of elements grouped in the cluster (if the element does not belong to any cluster, this number is 1).', 'no-unsafe-inline' )
			. '</p>'
			. '<p>'
			. esc_html__( 'The "Whitelist" column indicates whether the execution of the script or cluster code is authorized ("WL") or not ("BL").', 'no-unsafe-inline' )
			. '</p>'
			. '<p>'
			. esc_html__( 'The "Pages" column contains a list of the pages where the code (or codes in the cluster) was seen. The list is visible by opening the select drop-down.', 'no-unsafe-inline' )
			. '</p>'
			. '<p>'
			. esc_html__( 'The "Last seen" column shows the date and time of the last time the code (or one of the codes in the cluster) was detected on the pages of your site.', 'no-unsafe-inline' )
			. esc_html__( 'This information is useful for identifying obsolete code no longer present on your site (or never legitimately present).', 'no-unsafe-inline' )
			. '</p>';
		$content['nunil-inline-uncluster']        = '<p>'
			. esc_html__( 'The "Uncluster" link under the cluster name (if any) in the "Cluster" column allows you to make ungrouped the codes that have been grouped by removing the cluster from the database.', 'no-unsafe-inline' )
			. '</p>'
			. '<p>'
			. esc_html__( 'Clusters can only be produced by the clustering procedure, executable from the tools tab.', 'no-unsafe-inline' )
			. '</p>';
		$content['nunil-inline-whitelist']        = '<p>'
			. esc_html__( 'To authorize inline scripts or internal styles you must explicitly whitelist them (using the link present in each line in the corresponding column, or selecting the scripts and styles and using the selection and the bulk operations button).', 'no-unsafe-inline' ) . '<br>'
			. esc_html__( 'Scripts and styles already whitelisted can be excluded by using the corresponding link or massive action in the same way.', 'no-unsafe-inline' )
			. '</p>';
		$content['nunil-inline-delete']           = '<p>'
			. esc_html__( 'You can delete an inline script or internal style (or scripts and styles clustered together) from your database using the link in each row of the "Script" column or the commands for bulk action.', 'no-unsafe-inline' )
			. '</p>';
		$content['nunil-events-main']             = '<p>'
			. esc_html__( 'Event handlers are scripts that are automatically executed when an event occurs.', 'no-unsafe-inline' ) . '<br>'
			. esc_html__( 'Event handlers are embedded in documents as attributes of HTML tags to which you assign JavaScript code to execute.', 'no-unsafe-inline' ) . '<br>'
			. esc_html__( 'In the "Script" column, you can see the script executed when the event occurs.', 'no-unsafe-inline' ) . '<br>'
			. esc_html__( 'By examining its contents, you can make certain it is a legitimate script and not code injected by an attacker when the capture option is on.', 'no-unsafe-inline' ) . '</strong>'
			. '</p>'
			. '<p><strong>'
			. esc_html__( 'The event handler scripts whitelisted through this tab are authorized either by injecting in your pages an inline script created on the fly by the plugin (default) or, with the option use_unsafe-hashes (not recommended), by leaving them in place and adding their hashes and the \'unsafe-hashes\' keyword to the policy. The others are blocked in both cases.', 'no-unsafe-inline' ) . '</strong>'
			. '</p>'
			. '<p>'
			. esc_html__( 'The injected script runs every whitelisted handler as the browser runs the attribute: with this set to the element, the event in event, the names looked up on the element, on its form and on the document, the event cancelled if the handler returns false, and the window events written on <body> (onload, onresize, onbeforeunload…) attached to window. The load and error events of stylesheets, images and scripts that happen before the end of the page are recorded by a small script at the start of <head>.', 'no-unsafe-inline' ) . '<br>'
			. esc_html__( 'Only the handlers in the HTML of the page are moved: handlers in HTML added later by JavaScript are still blocked by the policy.', 'no-unsafe-inline' )
			. '</p>'
			. '<p>'
			. esc_html__( 'The authorization mode of the event handlers scripts can be chosen by selecting the appropriate option.', 'no-unsafe-inline' )
			. '<p>'
			. '</p>'
			. '<p>'
			. esc_html__( 'The table shows the HTML tag used to insert the inline stuff.', 'no-unsafe-inline' ) . '<br>'
			. esc_html__( 'Also, the table shows the \'id\' attribute of the HTML tag (if any).', 'no-unsafe-inline' )
			. '</p>'
			. esc_html__( 'In the "Event" column is there the event tag attribute of the HTML tag.', 'no-unsafe-inline' )
			. '<p><strong>'
			. esc_html__( 'Clusters:', 'no-unsafe-inline' )
			. '</strong></br>'
			. esc_html__( 'The name of the cluster to which the script is assigned is displayed in the "Cluster" column.', 'no-unsafe-inline' ) . '<br>'
			. esc_html__( 'This name is generated randomly when the database data is processed by the clustering procedure. The name is not important, but if the column shows \'Unclustered\' it means the script has not been grouped with other similar.', 'no-unsafe-inline' ) . '<br><b>'
			. esc_html__( 'We aim to cluster together scripts generated by the same backend code.', 'no-unsafe-inline' ) . '</b><br>'
			. esc_html__( 'The "Cl.\'s Numerosity" column indicates the number of scripts grouped in the cluster (if the script does not belong to any cluster, this number is 1).', 'no-unsafe-inline' )
			. '</p>'
			. '<p>'
			. esc_html__( 'The "Whitelist" column indicates whether the execution of the script or cluster code is authorized ("WL") or not ("BL").', 'no-unsafe-inline' )
			. '</p>'
			. '<p>'
			. esc_html__( 'The "Pages" column contains a list of the pages where the code (or codes in the cluster) was seen. The list is visible by opening the select drop-down.', 'no-unsafe-inline' )
			. '</p>'
			. '<p>'
			. esc_html__( 'The "Last seen" column shows the date and time of the last time the code (or one of the codes in the cluster) was detected on the pages of your site.', 'no-unsafe-inline' )
			. esc_html__( 'This information is useful for identifying obsolete code no longer present on your site (or never legitimately present).', 'no-unsafe-inline' )
			. '</p>';
		$content['nunil-events-uncluster']        = '<p>'
			. esc_html__( 'The "Uncluster" link under the cluster name (if any) in the "Cluster" column allows you to make ungrouped the scripts that have been grouped by removing the cluster from the database.', 'no-unsafe-inline' )
			. '</p>'
			. '<p>'
			. esc_html__( 'Clusters can only be produced by the clustering procedure executable from the tools tab.', 'no-unsafe-inline' )
			. '</p>';
		$content['nunil-events-whitelist']        = '<p>'
			. esc_html__( 'To authorize inline event handlers scripts you must explicitly whitelist them (using the link present in each line in the corresponding column, or selecting the scripts and using the selection and the bulk operations button).', 'no-unsafe-inline' ) . '<br>'
			. esc_html__( 'Scripts already whitelisted can be excluded by using the corresponding link or massive action in the same way.', 'no-unsafe-inline' )
			. '</p>';
		$content['nunil-events-delete']           = '<p>'
			. esc_html__( 'You can delete an event handler script (or scripts clustered together) from your database using the link in each row of the "Script" column or the commands for bulk action.', 'no-unsafe-inline' )
			. '</p>';
		$content['nunil-settings-main']           = '<p>'
			. esc_html__( 'From this page, you can set the main options that regulate the operation of the plugin.', 'no-unsafe-inline' )
			. '</p>'
			. '<p>'
			. esc_html__( 'You can use the links contained on the page to check the specifications of the individual directives that the plugin can manage.', 'no-unsafe-inline' )
			. '</p>'
			. '<p>'
			. esc_html__( 'Every single option is documented in the additional help pages.', 'no-unsafe-inline' )
			. '</p>';
		$content['nunil-directives-managed']      = '<h1>' . esc_html__( 'Directives managed', 'no-unsafe-inline' ) . '</h1>'
			. '<pre>'
			. '<i>' . esc_html__( 'Options name', 'no-unsafe-inline' ) . '</i>: <b>directive</b>_enabled<br>'
			. '<i>' . esc_html__( 'Options values', 'no-unsafe-inline' ) . '</i>: <b>1</b>: ' . esc_html__( 'enabled', 'no-unsafe-inline' ) . ', <b>0</b>: ' . esc_html__( 'disabled', 'no-unsafe-inline' )
			. '</pre>'
			. '<p>'
			. esc_html__( 'This version of the plugin can handle some: fetch directives, document directives, navigation directives, reporting directives and the "upgrade-insecure-requests" directive.', 'no-unsafe-inline' )
			. '</p>'
			. '<p>'
			. esc_html__( 'More directives could be added in future releases.', 'no-unsafe-inline' )
			. '</p>'
			. '<p>'
			. esc_html__( 'In the "Managed Directives" section, it is possible to enable or disable the single fetch directives, document directives and navigation directives that the plugin can set; if a directive is disabled, no value will be set in the "Content Security Policy" sent to the browsers, nor will it be possible to set a default value.', 'no-unsafe-inline' )
			. '</p>';
		$content['nunil-external-sources']        = '<p>'
			. sprintf(
				// translators: %1$s and %2$s are opening and closing tag for a link in CSP3 specs' page.
				esc_html__( 'Many directives\' values consist of %1$ssource lists%2$s: sets of strings which identify content that can be fetched and potentially embedded or executed.', 'no-unsafe-inline' ),
				'<a href="https://www.w3.org/TR/CSP3/#grammardef-serialized-source-list" target="_blank" rel="noopener noreferrer">',
				'</a>'
			)
			. '</p>'
			. '<p>'
			. esc_html__( 'These settings manage how external sources will be included in your CSP.', 'no-unsafe-inline' )
			. '</p>';
		$content['nunil-external-sources-base'] = '<h1>' . esc_html__( 'External sources, base identification.', 'no-unsafe-inline' ) . '</h1>'
			. '<pre>'
			. '<i>' . esc_html__( 'Option name', 'no-unsafe-inline' ) . '</i>: <b>external_host_mode</b><br>'
			. '<i>' . esc_html__( 'Option values', 'no-unsafe-inline' ) . '</i>: '
			. '<b>\'host\'</b>: ' . esc_html__( 'hostname', 'no-unsafe-inline' ) . ', '
			. '<b>\'sch-host\'</b>: ' . esc_html__( 'scheme://hostname', 'no-unsafe-inline' ) . ', '
			. '<b>\'domain\'</b>: ' . esc_html__( 'domain', 'no-unsafe-inline' ) . ', '
			. '<b>\'resource\'</b>: ' . esc_html__( 'resource url', 'no-unsafe-inline' )
			. '</pre>'
			. '<p>'
			. esc_html__( 'With this option you can choose the scheme with which the sources, found in your pages, will be suggested to you in the "Base rules" tab.', 'no-unsafe-inline' )
			. '</p>'
			. '<p>'
			. esc_html__( 'This option does not prevent you from manually entering sources in, using a scheme other than the one selected.', 'no-unsafe-inline' )
			. '</p>'
			. '<p>'
			. esc_html__( 'With \'domain\', a source is suggested for the registrable domain of each host and its subdomains (www.example.co.uk gives example.co.uk and *.example.co.uk): the domain is found with the Public Suffix List. IP addresses, hosts without dots and hosts that are public suffixes themselves (such as github.io) are suggested as they are, because a wildcard would allow the sites of other owners.', 'no-unsafe-inline' )
			. '</p>';
		$content['nunil-external-source-mode']  = '<h1>' . esc_html__( 'External source csp mode', 'no-unsafe-inline' ) . '</h1>'
			. '<pre>'
			. '<i>' . esc_html__( 'Option name', 'no-unsafe-inline' ) . '</i>: <b>script-src_mode</b><br>'
			. '<i>' . esc_html__( 'Option values', 'no-unsafe-inline' ) . '</i>: '
			. '<b>\'nonce\'</b>: ' . esc_html__( 'use nonce', 'no-unsafe-inline' ) . ', '
			. '<b>\'hash\'</b>: ' . esc_html__( 'use sha hashes', 'no-unsafe-inline' ) . ', '
			. '<b>\'none\'</b>: ' . esc_html__( 'only base rule', 'no-unsafe-inline' )
			. '</pre>'
			. '<pre>'
			. '<i>' . esc_html__( 'Option name', 'no-unsafe-inline' ) . '</i>: <b>style-src_mode</b><br>'
			. '<i>' . esc_html__( 'Option values', 'no-unsafe-inline' ) . '</i>: '
			. '<b>\'nonce\'</b>: ' . esc_html__( 'use nonce', 'no-unsafe-inline' ) . ', '
			. '<b>\'none\'</b>: ' . esc_html__( 'only base rule', 'no-unsafe-inline' )
			. '</pre>'
			/**
			 * In CSP3 hashes are only allowed for inline script, inline styles and external script
			 * but support for external styles or imgs in the specification has not been announced
			 * https://www.w3.org/TR/CSP3/#external-hash
			 * . '<pre>'
			 * . '<i>' . esc_html__( 'Option name', 'no-unsafe-inline' ) . '</i>: <b>img-src_mode</b><br>'
			 * . '<i>' . esc_html__( 'Option values', 'no-unsafe-inline' ) . '</i>: '
			 * . '<b>\'hash\'</b>: ' . esc_html__( 'use sha hashes', 'no-unsafe-inline' ) . ', '
			 * . '<b>\'none\'</b>: ' . esc_html__( 'only base rule', 'no-unsafe-inline' )
			 * . '</pre>'
			 */
			. '<p>'
			. esc_html__( 'With these settings you can choose how to identify allowed scripts and external css in your CSP.', 'no-unsafe-inline' ) . '<br>'
			. '<b>' . esc_html__( '\'nonce\' can be used only for nonceable elements ( <script> and <link> ).', 'no-unsafe-inline' ) . '</b><br>'
			. '<b>' . esc_html__( '\'hash\' is not supported for <link>.', 'no-unsafe-inline' ) . '</b><br>'
			. esc_html__( 'Based on the CSP3 specifications, the external resources identified by hash must also have an "integrity" attribute set. The integrity attribute is currently supported only for <script> and <link> tags.', 'no-unsafe-inline' ) . '<br>'
			. '</p>'
			. '<p>'
			. esc_html__( 'If you are using \'nonce\', the plugin will dynamically add a nonce attribute to script and link tags when those tags are used to include external resources in advance authorized by the "External whitelist" tab.', 'no-unsafe-inline' ) . '<br>'
			. esc_html__( 'If you are using \'hash\', the plugin will dynamically add individual hashes in the CSP directives related to external resources in advance authorized by the "External whitelist" tab only in the individual pages of your site where these resources are used.', 'no-unsafe-inline' )
			. '</p>';
		$content['nunil-external-hash-algos'] = '<h1>' . esc_html__( 'Select which hashes to use', 'no-unsafe-inline' ) . '</h1>'
			. '<pre>'
			. '<i>' . esc_html__( 'Option name', 'no-unsafe-inline' ) . '</i>: <b>sri_sha256</b><br>'
			. '<i>' . esc_html__( 'Option values', 'no-unsafe-inline' ) . '</i>: <b>1</b>: ' . esc_html__( 'enabled', 'no-unsafe-inline' ) . ', <b>0</b>: ' . esc_html__( 'disabled', 'no-unsafe-inline' )
			. '</pre>'
			. '<pre>'
			. '<i>' . esc_html__( 'Option name', 'no-unsafe-inline' ) . '</i>: <b>sri_sha384</b><br>'
			. '<i>' . esc_html__( 'Option values', 'no-unsafe-inline' ) . '</i>: <b>1</b>: ' . esc_html__( 'enabled', 'no-unsafe-inline' ) . ', <b>0</b>: ' . esc_html__( 'disabled', 'no-unsafe-inline' )
			. '</pre>'
			. '<pre>'
			. '<i>' . esc_html__( 'Option name', 'no-unsafe-inline' ) . '</i>: <b>sri_sha512</b><br>'
			. '<i>' . esc_html__( 'Option values', 'no-unsafe-inline' ) . '</i>: <b>1</b>: ' . esc_html__( 'enabled', 'no-unsafe-inline' ) . ', <b>0</b>: ' . esc_html__( 'disabled', 'no-unsafe-inline' )
			. '</pre>'
			. esc_html__( 'These options allow you to choose which algorithms use for the calculation of the cryptographic hashes used for external resources.', 'no-unsafe-inline' )
			. '</p>'
			. '<p>'
			. esc_html__( 'You have to select at least one if you are using the SRI and/or if you are using the identification of external resources with individual hashes.', 'no-unsafe-inline' )
			. '</p>'
			. '<p>'
			. esc_html__( 'If you use more algorithms, the hashes calculated with these latter will all be used (both as sources in CSP directives, and as like integrity metadata).', 'no-unsafe-inline' )
			. '</p>'
			. '<p>'
			. esc_html__( 'Elements would be allowed to execute only if they contain integrity metadata that matches the policy.', 'no-unsafe-inline' )
			. '</p>';
		$content['nunil-use-sri']             = '<h1>' . esc_html__( 'Use Subresource Integrity', 'no-unsafe-inline' ) . '</h1>'
			. '<pre>'
			. '<i>' . esc_html__( 'Option name', 'no-unsafe-inline' ) . '</i>: <b>sri_script</b><br>'
			. '<i>' . esc_html__( 'Option values', 'no-unsafe-inline' ) . '</i>: <b>1</b>: ' . esc_html__( 'enabled', 'no-unsafe-inline' ) . ', <b>0</b>: ' . esc_html__( 'disabled', 'no-unsafe-inline' )
			. '</pre>'
			. '<pre>'
			. '<i>' . esc_html__( 'Option name', 'no-unsafe-inline' ) . '</i>: <b>sri_link</b><br>'
			. '<i>' . esc_html__( 'Option values', 'no-unsafe-inline' ) . '</i>: <b>1</b>: ' . esc_html__( 'enabled', 'no-unsafe-inline' ) . ', <b>0</b>: ' . esc_html__( 'disabled', 'no-unsafe-inline' )
			. '</pre>'
			. esc_html__( 'Subresource Integrity is a mechanism by which user agents may verify that a fetched resource has been delivered without unexpected manipulation.', 'no-unsafe-inline' )
			. '</p>'
			. '<p>'
			. esc_html__( 'In this way it is possible to block the loading or execution of a resource if its contents is different from the expected one.', 'no-unsafe-inline' )
			. '</p>'
			. '<p>'
			. esc_html__( 'The specifications of the "Subresource Integrity" extend two HTML elements with an integrity attribute that contains a cryptographic hash of the resource representation that the author expects to load.', 'no-unsafe-inline' ) . '<br>'
			. esc_html__( 'By adding the integrity assignment hash to the HTML element allows the user agent to verify that the data loaded by a certain URL correspond to the expected hash and, otherwise, block the execution.', 'no-unsafe-inline' )
			. '</p>'
			. '<p>'
			. sprintf(
				// translators: %s is the link to a paragraph in SRI specifications.
				esc_html__( 'Right now SRI specs (%s) states that "a new integrity attribute is added to the list of content attributes for the link and script elements"', 'no-unsafe-inline' ),
				'<a href="https://w3c.github.io/webappsec-subresource-integrity/#verification-of-html-document-subresources" target="_blank" rel="noopener noreferrer">https://w3c.github.io/webappsec-subresource-integrity/#verification-of-html-document-subresources</a>'
			) . '<br>'
			. esc_html__( 'A Note in specs says: "A future revision of this specification is likely to include integrity support for all possible subresources, i.e., a, audio, embed, iframe, img, link, object, script, source, track, and video elements."', 'no-unsafe-inline' )
			. '</p>'
			. '<p>'
			. '<b>' . esc_html__( 'Certificates', 'no-unsafe-inline' ) . '</b>: '
			. esc_html__( 'The plugin computes the hashes by fetching the files from the server, also the files of the site, and always verifies the certificate: the browser trusts the hash of the file fetched. If the server does not trust the certificate of the site (self-signed, or issued by a private authority), the files cannot be fetched and the log shows an error as "cURL error 60". Install a certificate that the server trusts, or add the private authority to the certificates of the server.', 'no-unsafe-inline' )
			. '</p>'
			. '<p>'
			. esc_html__( 'Only on a local test site, you can disable the verification for the host of the site with a mu-plugin, for example wp-content/mu-plugins/test-ssl-localhost.php (replace localhost with the host name of the test site):', 'no-unsafe-inline' )
			. '</p>'
			. '<pre>' . esc_html(
				"<?php\n"
				. "// Only for a local test site. Never on a site in production.\n"
				. "add_filter(\n"
				. "\t'http_request_args',\n"
				. "\tfunction ( \$args, \$url ) {\n"
				. "\t\tif ( 'localhost' === wp_parse_url( \$url, PHP_URL_HOST ) ) {\n"
				. "\t\t\t\$args['sslverify'] = false;\n"
				. "\t\t}\n"
				. "\t\treturn \$args;\n"
				. "\t},\n"
				. "\t10,\n"
				. "\t2\n"
				. ');'
			) . '</pre>'
			. '<p>'
			. '<b>' . esc_html__( 'Warning', 'no-unsafe-inline' ) . '</b>: '
			. esc_html__( 'never use it on a site in production: without the verification, whoever is between the server and the address of the site (for example a proxy or a CDN in front of the site) can send a modified file, whose hash the plugin would then allow. Remove the mu-plugin when the tests are finished.', 'no-unsafe-inline' )
			. '</p>';
		$content['nunil-inline-script-mode'] = '<h1>' . esc_html__( 'Inline script mode', 'no-unsafe-inline' ) . '</h1>'
			. '<pre>'
			. '<i>' . esc_html__( 'Option name', 'no-unsafe-inline' ) . '</i>: <b>inline_scripts_mode</b><br>'
			. '<i>' . esc_html__( 'Option values', 'no-unsafe-inline' ) . '</i>: '
			. '<b>\'nonce\'</b>: ' . esc_html__( 'nonce', 'no-unsafe-inline' ) . ', '
			. '<b>\'sha256\'</b>: ' . esc_html__( 'sha256', 'no-unsafe-inline' ) . ', '
			. '<b>\'sha384\'</b>: ' . esc_html__( 'sha384', 'no-unsafe-inline' ) . ', '
			. '<b>\'sha512\'</b>: ' . esc_html__( 'sha512', 'no-unsafe-inline' )
			. '</pre>'
			. '<p>'
			. esc_html__( 'With this option you can choose how inline contents, present in your pages and authorized in the "Inline Whitelist" tab, will be identified in your "Content Security Policy".', 'no-unsafe-inline' )
			. '</p>'
			. '<p>'
			. esc_html__( 'You can choose to identify these contents through a cryptographic hash or by means of a nonce generated at each view.', 'no-unsafe-inline' )
			. '</p>'
			. '<p>'
			. '<b>' . esc_html__( 'Page caches', 'no-unsafe-inline' ) . '</b>: '
			. esc_html__( 'A nonce has to change at every response, while a page cache sends the same page to many visitors: the cached nonces do not match the policy of a new response, so scripts and styles are blocked, or, if the policy is cached too, every visitor receives the same nonce, which can then be known in advance.', 'no-unsafe-inline' )
			. '</p>'
			. '<p>'
			. esc_html__( 'Many page caches (the cache plugins) store only the HTML and serve it without the headers sent by WordPress. With hashes, the plugin also puts the policy in the page, with <meta http-equiv>, so that it is cached with the page; a policy in <meta> cannot contain report-uri, report-to, frame-ancestors and sandbox, and cannot be report-only. Some caches store the page before the plugin processes it: with W3 Total Cache, Hummingbird, WP Fastest Cache, WP-Optimize and WP Super Cache the plugin processes the page just before the cache stores it (filter no_unsafe_inline_processing_hooks for other caches). Caches of the web server, of a proxy or of a CDN can keep the headers too: with hashes the cached policy stays valid.', 'no-unsafe-inline' )
			. ' ' . esc_html__( 'Optimization plugins that delay the scripts until the first interaction of the visitor, as LiteSpeed Cache with "Load JS Deferred" set to "Delayed", run the delayed inline scripts as blob: URLs, which the policy blocks: the page of the plugin warns when this option is set.', 'no-unsafe-inline' )
			. '</p>'
			. '<p>'
			. esc_html__( 'With nonces and a page cache, the page of the plugin shows a notice with the "Use hashes" button: it sets hashes for inline scripts and styles (sha256) and for external scripts, with Subresource Integrity, and allows external styles by their host (there are no hashes for external stylesheets). What changes with hashes:', 'no-unsafe-inline' )
			. '</p><ul>'
			. '<li>' . esc_html__( 'the styles and scripts added by the scripts of the page no longer receive a nonce: with the option fix_setattribute_style the styles are applied anyway, and the external scripts found by the violation reports are allowed by their hash once whitelisted and hashed (Hash action); the inline scripts are blocked, unless their content is already allowed or \'strict-dynamic\' is used;', 'no-unsafe-inline' ) . '</li>'
			. '<li>' . esc_html__( 'a whitelisted external script without a hash (the hash is computed when the script is captured, and is missing if the script could not be fetched) is blocked: the notice lists these scripts, and the External scripts tab marks the missing hashes; use the Rehash action;', 'no-unsafe-inline' ) . '</li>'
			. '<li>' . esc_html__( 'an external script whose file changes at the same address is blocked until its hash is computed again (Rehash).', 'no-unsafe-inline' ) . '</li>'
			. '</ul><p>'
			. esc_html__( 'To keep nonces, exclude from the page cache the pages protected by the plugin, in the settings of the cache.', 'no-unsafe-inline' )
			. '</p>'
			. '<p>'
			. esc_html__( 'After changing the modes, the whitelists or the base rules, empty the page cache: the pages already cached keep the policy they were stored with. The "Check page cache" button, in the Tools tab, and a test of Site Health request the home page as an anonymous visitor and tell whether the cached pages reach the visitors with the policy.', 'no-unsafe-inline' )
			. ' ' . esc_html__( 'A positive result means that no response of the check was without the policy, also when no cached page reached the check.', 'no-unsafe-inline' )
			. '</p>'
			. '<p>'
			. esc_html__( 'With hashes, do not let the page cache, or an optimization plugin, minify inline scripts and styles (for example the option "Minify HTML including inline CSS and JavaScript" of Cache Enabler): it changes them after the plugin computed their hashes, and the browser blocks them. The check of the page cache finds these changes.', 'no-unsafe-inline' )
			. ' ' . esc_html__( 'Combined files have no integrity attribute and are allowed by their host: keep \'self\' in script-src and style-src. After enabling a CDN that rewrites the addresses of scripts and styles, capture the pages again or add the host of the CDN to the base rules. The FAQ of the plugin lists the page caches and optimization plugins tested and their known problems.', 'no-unsafe-inline' )
			. '</p>';

		$content['nunil-misc'] = '<h1>' . esc_html__( 'Misc Options', 'no-unsafe-inline' ) . '</h1>'
			. '<pre>'
			. '<i>' . esc_html__( 'Option name', 'no-unsafe-inline' ) . '</i>: <b>use_strict-dynamic</b><br>'
			. '<i>' . esc_html__( 'Option values', 'no-unsafe-inline' ) . '</i>: <b>1</b>: ' . esc_html__( 'enabled', 'no-unsafe-inline' ) . ', <b>0</b>: ' . esc_html__( 'disabled', 'no-unsafe-inline' )
			. '</pre>'
			. '<p>'
			. esc_html__( 'Choose here if to add \'strict-dynamic\' in script-src or not (until 1.3.x also in default-src: without script-src it blocked every script).', 'no-unsafe-inline' )
			. '</p>'
			. '<p>'
			. esc_html__( 'With \'strict-dynamic\' the browsers that support it (CSP3) allow the scripts added by allowed scripts (with appendChild(), insertBefore() and the other methods, external and inline), from any host, and ignore the hosts, \'self\' and the schemes of script-src: the scripts in the HTML of the page are allowed only by their nonce or by their hash (with the integrity attribute). Without it, the scripts added by scripts are allowed only by the base rules of script-src or, in hash mode, by their hash (scripts with tag "v-capt", Hash action); the inline ones are blocked. \'strict-dynamic\' does not allow the scripts written with document.write(). Enabled by default on the new installations since 1.4.0.', 'no-unsafe-inline' )
			. '</p>'
			. '<p>'
			. esc_html__( 'A script that loads other scripts from data that an attacker can control (an attribute of the page, a parameter of the address) becomes, with \'strict-dynamic\', a way to run the code of the attacker.', 'no-unsafe-inline' )
			. '</p>'
			. '<hr>'
			. '<pre>'
			. '<i>' . esc_html__( 'Option name', 'no-unsafe-inline' ) . '</i>: <b>emulate_strict-dynamic</b><br>'
			. '<i>' . esc_html__( 'Option values', 'no-unsafe-inline' ) . '</i>: <b>1</b>: ' . esc_html__( 'enabled', 'no-unsafe-inline' ) . ', <b>0</b>: ' . esc_html__( 'disabled', 'no-unsafe-inline' )
			. '</pre>'
			. '<p>'
			. esc_html__( 'Only with \'strict-dynamic\' and with nonces for the scripts: loads no-unsafe-inline-strict-dynamic.js, which gives the nonce to the scripts added with appendChild() and insertBefore(), for the browsers that support only CSP2 and ignore \'strict-dynamic\' (as Safari before 15.4). In the other browsers it changes nothing. As the other scripts of the plugin, the file must be whitelisted in the External scripts tab: if it is blocked, only those old browsers notice it. On the update from 1.3.x, where the option is enabled for the sites with \'strict-dynamic\', the file is whitelisted automatically if no-unsafe-inline-fix-style.js is.', 'no-unsafe-inline' )
			. '</p>'
			. '<hr>'
			. '<pre>'
			. '<i>' . esc_html__( 'Option name', 'no-unsafe-inline' ) . '</i>: <b>nonce_document_write</b><br>'
			. '<i>' . esc_html__( 'Option values', 'no-unsafe-inline' ) . '</i>: <b>1</b>: ' . esc_html__( 'enabled', 'no-unsafe-inline' ) . ', <b>0</b>: ' . esc_html__( 'disabled', 'no-unsafe-inline' )
			. '</pre>'
			. '<p>'
			. esc_html__( 'With the option fix_setattribute_style and nonces for the scripts: the <script> written with document.write() and document.writeln() receive the nonce. They are inserted by the parser, so \'strict-dynamic\' does not allow them, in any browser. For old code, as some advertising code; with this option also a <script> that an attacker managed to pass to document.write() runs.', 'no-unsafe-inline' )
			. '</p>'
			. '<p>'
			. esc_html__( 'The same holds for the <script> in the HTML of the documents that the scripts of your pages create as blob: URLs, which inherit the policy of the page: for example the canvas of the block editor, an iframe whose HTML is built by the editor with the scripts and stylesheets of the themes and plugins for the editor. The option fix_setattribute_style always gives the nonce to their <style> and <link> (with the inline styles by hash it applies their <style> and their style attributes through the CSSOM), and loads in them a copy of no-unsafe-inline-fix-style.js, so that the styles added later to the canvas are allowed too; their <script> receive the nonce only with this option. Without \'strict-dynamic\' the external scripts of such a document are allowed also by the sources of the policy (for example \'self\').', 'no-unsafe-inline' )
			. '</p>'
			. '<p>'
			. esc_html__( 'Until 1.3.x the option fix_setattribute_style gave the nonce to all these scripts, with or without \'strict-dynamic\'. On the update the two options are enabled where they keep the behaviour of the site: the emulation only with \'strict-dynamic\'.', 'no-unsafe-inline' )
			. '</p>'
			. '<hr>'
			. '<pre>'
			. '<i>' . esc_html__( 'Option name', 'no-unsafe-inline' ) . '</i>: <b>no-unsafe-inline_upgrade_insecure</b><br>'
			. '<i>' . esc_html__( 'Option values', 'no-unsafe-inline' ) . '</i>: <b>1</b>: ' . esc_html__( 'enabled', 'no-unsafe-inline' ) . ', <b>0</b>: ' . esc_html__( 'disabled', 'no-unsafe-inline' )
			. '</pre>'
			. '<p>'
			. esc_html__( 'Choose here if to add \'upgrade-insecure-requests\' to your "Content Security Policy"; this will instruct a user agent to upgrade a priori insecure resource requests to secure transport before fetching them. Enable it only if the site is served over HTTPS: on a site with http the browser requests every resource with https, and they do not load. On activation it is enabled only if the home URL starts with https.', 'no-unsafe-inline' )
			. '</p>'
			. '<hr>'
			. '<pre>'
			. '<i>' . esc_html__( 'Option name', 'no-unsafe-inline' ) . '</i>: <b>protect_admin</b><br>'
			. '<i>' . esc_html__( 'Option values', 'no-unsafe-inline' ) . '</i>: <b>1</b>: ' . esc_html__( 'enabled', 'no-unsafe-inline' ) . ', <b>0</b>: ' . esc_html__( 'disabled', 'no-unsafe-inline' )
			. '</pre>'
			. '<p>'
			. esc_html__( 'Choose here if to output "Content Security Policy"\'s header in admin pages of your site.', 'no-unsafe-inline' )
			. '</p>'
			. '<hr>'
			. '<pre>'
			. '<i>' . esc_html__( 'Option name', 'no-unsafe-inline' ) . '</i>: <b>admin_nonces</b><br>'
			. '<i>' . esc_html__( 'Option values', 'no-unsafe-inline' ) . '</i>: <b>1</b>: ' . esc_html__( 'enabled', 'no-unsafe-inline' ) . ', <b>0</b>: ' . esc_html__( 'disabled', 'no-unsafe-inline' )
			. '</pre>'
			. '<p>'
			. esc_html__( 'Enabled (default), in the admin area (is_admin()) inline scripts and styles, external scripts and external styles use nonces, also when the public pages use hashes. Hashes are needed only for pages stored by a page cache, which would repeat the nonces, and the admin area is never cached. With nonces the <style> elements added by the scripts of WordPress (many in the editor and in the settings) receive the nonce from no-unsafe-inline-fix-style.js. The button "Use hashes" changes only the public pages. wp-login.php, the REST API and the preview of the Customizer are not admin pages: they follow the modes of the public pages. The option acts only when the policy is sent also in the admin area (protect_admin): otherwise the field is disabled and its value is kept.', 'no-unsafe-inline' )
			. '</p>'
			. '<hr>'
			. '<pre>'
			. '<i>' . esc_html__( 'Option name', 'no-unsafe-inline' ) . '</i>: <b>capture_admin</b><br>'
			. '<i>' . esc_html__( 'Option values', 'no-unsafe-inline' ) . '</i>: <b>1</b>: ' . esc_html__( 'enabled', 'no-unsafe-inline' ) . ', <b>0</b>: ' . esc_html__( 'disabled', 'no-unsafe-inline' )
			. '</pre>'
			. '<p>'
			. esc_html__( 'Choose here if to capture data to be used in "Content Security Policy" for admin pages of your site.', 'no-unsafe-inline' )
			. '</p>'
			. '<hr>'
			. '<pre>'
			. '<i>' . esc_html__( 'Option name', 'no-unsafe-inline' ) . '</i>: <b>use_unsafe-hashes</b><br>'
			. '<i>' . esc_html__( 'Option values', 'no-unsafe-inline' ) . '</i>: <b>1</b>: ' . esc_html__( 'enabled', 'no-unsafe-inline' ) . ', <b>0</b>: ' . esc_html__( 'disabled', 'no-unsafe-inline' )
			. '</pre>'
			. '<p>'
			. esc_html__( 'Without \'unsafe-hashes\' the hashes in script-src and style-src apply only to the <script> and <style> elements. With \'unsafe-hashes\' they apply also to the event handler and style attributes (and to javascript: URLs): an attribute is allowed if the hash of its value is in the directive. \'unsafe-hashes\' alone allows nothing.', 'no-unsafe-inline' )
			. '</p>'
			. '<p>'
			. esc_html__( 'Disabled (default, recommended): the whitelisted event handler and style attributes are moved from the elements to a script and a stylesheet injected in the page, allowed by nonce or hash. The code of a handler is not left in an attribute, so it cannot be reused elsewhere, and the policy does not grow with the attributes. The handlers are attached when the injected script runs, at the end of the page; a copy of an element made by a script (cloneNode(), innerHTML) does not have them.', 'no-unsafe-inline' )
			. '</p>'
			. '<p>'
			. esc_html__( 'Enabled: the whitelisted attributes stay in place and their hashes go in the policy, with \'unsafe-hashes\'; the others are blocked. The HTML is the original one and the browser runs the handlers itself. Enable it only if a theme or a plugin does not work with the moved attributes, e.g. scripts that clone elements with event handlers. The policy grows with every different value (a header too large can be refused by the server or a proxy) and, as the CSP specification warns, an attacker able to inject HTML can reuse a whitelisted handler or style on another element. Until 1.3.x this option added \'unsafe-hashes\' without hashes: all the attributes were blocked.', 'no-unsafe-inline' )
			. '</p>'
			. '<p>'
			. esc_html__( 'The event handler and style attributes inside a <template> element, as the declarative shadow roots (<template shadowrootmode="open">), are left in place: the injected script and stylesheet do not reach a shadow root, nor the content of a template that a script clones later. Since 1.4.0 they are allowed by hash, with \'unsafe-hashes\', also with this option disabled. The <script> and <style> elements inside a template receive the nonce or the hash as the others.', 'no-unsafe-inline' )
			. '</p>'
			. '<p>'
			. esc_html__( 'The documents of the srcdoc attributes of the iframes have the policy of the page, but the injected script and stylesheet do not reach them. Since 1.4.0 their contents are captured as those of the page; their whitelisted <script> and <style> elements receive the nonce or the hash, and their whitelisted event handler and style attributes are left in place and allowed by their hashes, with \'unsafe-hashes\' in script-src and style-src, also with this option disabled. These hashes allow the same attributes also in the page.', 'no-unsafe-inline' )
			. '</p>'
			. '<hr>'
			. '<pre>'
			. '<i>' . esc_html__( 'Option name', 'no-unsafe-inline' ) . '</i>: <b>fix_setattribute_style</b><br>'
			. '<i>' . esc_html__( 'Option values', 'no-unsafe-inline' ) . '</i>: <b>1</b>: ' . esc_html__( 'enabled', 'no-unsafe-inline' ) . ', <b>0</b>: ' . esc_html__( 'disabled', 'no-unsafe-inline' )
			. '</pre>'
			. '<p>'
			. esc_html__( 'By enabling this option, scripts will be injected into your pages to get around some uses of the methods: Element.setAttribute(), Element.insertAdjacentHTML(), Element.innerHTML setter, Node.appendChild(), Node.insertBefore() in the scripts of your pages.', 'no-unsafe-inline' )
			. '</p>'
			. '<p>'
			. esc_html__( 'The script of this option applies the inline styles set by the scripts of your pages through CSSOM, and gives the nonce to the <style> and <link> that they add. Since 1.4.0 it gives no nonce to the <script> that they add (see the options emulate_strict-dynamic and nonce_document_write), and it also works in the HTML documents that the scripts create as blob: URLs, as the canvas of the block editor, and in the empty iframes whose HTML they write with document.write() or build with the methods of the DOM, as the editor of the classic editor (TinyMCE). It also covers the shadow roots of the web components (innerHTML, setHTMLUnsafe(), appendChild(), insertBefore(), append(), prepend() and replaceChildren() of a shadow root) and the open declarative shadow roots in the HTML given to setHTMLUnsafe(). The closed shadow roots created by setHTMLUnsafe() (<template shadowrootmode="closed">) cannot be reached by scripts: their style attributes and, with hashes, their <style> elements get no styles.', 'no-unsafe-inline' )
			. '</p>'
			. '<p>'
			. esc_html__( 'Since 1.4.0 the empty iframes are prepared also when they are inserted in the document, so the styles are applied also when a script reaches the iframe only through window.frames or by name. Not covered: iframes with srcdoc (the style attributes in their HTML are allowed by hash, see use_unsafe-hashes), iframes read by a script before it sets their src to a page of the site, and the emulation of \'strict-dynamic\' inside iframes. In these cases the styles added by scripts inside the iframe can be blocked.', 'no-unsafe-inline' )
			. '</p>'
			. '<p>'
			. esc_html__( 'With the inline styles allowed by hash, the <style> elements added by the scripts of your pages cannot receive the nonce and their hash is not in the policy: the script of this option inserts them empty and adds their rules through CSSOM, which the policy does not govern, and the plugin adds the hash of the empty <style> to style-src. The styles added by the scripts allowed by the policy are applied, as in nonce mode, where they receive the nonce; the <style> elements of the page are still allowed only by their hash.', 'no-unsafe-inline' )
			. '</p>'
			. '<hr>'
			. '<pre>'
			. '<i>' . esc_html__( 'Option name', 'no-unsafe-inline' ) . '</i>: <b>add_wl_by_cluster_to_db</b><br>'
			. '<i>' . esc_html__( 'Option values', 'no-unsafe-inline' ) . '</i>: <b>1</b>: ' . esc_html__( 'enabled', 'no-unsafe-inline' ) . ', <b>0</b>: ' . esc_html__( 'disabled', 'no-unsafe-inline' )
			. '</pre>'
			. '<p>'
			. esc_html__( 'By enabling this option, the plugin will add to an authorized cluster of inline scripts, inline styles, style attributes or event handlers scripts, the new contents detected on the page and authorized by the classification function.', 'no-unsafe-inline' ) . '<br>'
			. esc_html__( 'You may need to activate this option to avoid having to frequently enable the capturing phase as it is not possible to know the clusters\' shape and to know a minimum needed numerosity of each cluster.', 'no-unsafe-inline' ) . '<br>'
			. '</p>'
			. '<p>'
			. esc_html__( 'However, this option can present a potential security risk if an attacker may be able to obtain the authorization for some scripts by voluntarily forcing the shape of the cluster to which they are brought back by the classification function.', 'no-unsafe-inline' ) . '<br>'
			. esc_html__( 'For this reason the option is disabled by default on new installations, and every script added to the database in this way is recorded in the logs (level info).', 'no-unsafe-inline' ) . '<br>'
			. '</p>'
			. '<p>'
			. esc_html__( 'A script authorized in this way also counts at once for the next scripts of the same page, but only one level: a script authorized only because it is close to a script learned in the same page is authorized but not learned. A chain of variants, each close to the previous one, advances by one link in a page, and by one more at each request, as the scripts authorized are saved in the database. The result depends on the order of the scripts in the page.', 'no-unsafe-inline' ) . '<br>'
			. '</p>'
			. '<p>'
			. esc_html__( 'A script is authorized by classification only if its distance from at least one script of the whitelisted cluster is not greater than the radius used to build the clusters (DBSCAN epsilon).', 'no-unsafe-inline' ) . '<br>'
			. '</p>'
			. '<hr>'
			. '<pre>'
			. '<i>' . esc_html__( 'Option name', 'no-unsafe-inline' ) . '</i>: <b>normalize_tokens</b><br>'
			. '<i>' . esc_html__( 'Option values', 'no-unsafe-inline' ) . '</i>: <b>1</b>: ' . esc_html__( 'enabled', 'no-unsafe-inline' ) . ', <b>0</b>: ' . esc_html__( 'disabled', 'no-unsafe-inline' )
			. '</pre>'
			. '<p>'
			. esc_html__( 'Many inline scripts of WordPress and of the plugins contain values that change at every visit or every few hours: the nonces of WordPress (they change every 12 hours and at every login) and the times. Each variant has its own hash, so a whitelisted script was blocked when its nonce changed, until its variants were captured and clustered.', 'no-unsafe-inline' )
			. '</p>'
			. '<p>'
			. esc_html__( 'With this option the plugin replaces these values before comparing the contents: a script is allowed if it is equal to a whitelisted script apart from these values, even after a single capture. The capture records such a variant as an occurrence of the row already recorded, instead of a new row. A value is replaced only if it is a whole string between quotes made of 10 hexadecimal characters (the nonces of WordPress) or of 9 or 10 digits (the times); numbers in the code and parts of longer strings (addresses, names) are never replaced.', 'no-unsafe-inline' )
			. '</p>'
			. '<p>'
			. esc_html__( 'Someone who can inject HTML in your pages could add a copy of a whitelisted script with other values of these strings: the code stays the same, only these values change (for instance a nonce not valid for the server). Other forms can be added with the filter no_unsafe_inline_normalized_tokens: add only values that are random for every visit, never values that change what a script does.', 'no-unsafe-inline' )
			. '</p>'
			. '<hr>'
			. '<pre>'
			. '<i>' . esc_html__( 'Option name', 'no-unsafe-inline' ) . '</i>: <b>max_response_header_size</b><br>'
			. '<i>' . esc_html__( 'Option values', 'no-unsafe-inline' ) . '</i>: <b>int</b>: ' . esc_html__( 'bytes value', 'no-unsafe-inline' )
			. '</pre>'
			. '<p>'
			. esc_html__( 'The HTTP response header size allowed by your server.', 'no-unsafe-inline' )
			. '</p>'
			. '<p>'
			. esc_html__( 'If your CSP is too large for this limit, a simplified CSP will be sent by a meta tag instead of using an HTTP header.', 'no-unsafe-inline' )
			. '</p>'
			. '<hr>'
			. '<h2>' . esc_html__( 'Trusted Types API', 'no-unsafe-inline' ) . '</h2>'
			. '<pre>'
			. '<i>' . esc_html__( 'Option name', 'no-unsafe-inline' ) . '</i>: <b>use_require-trusted-types-for</b><br>'
			. '<i>' . esc_html__( 'Option values', 'no-unsafe-inline' ) . '</i>: <b>1</b>: ' . esc_html__( 'enabled', 'no-unsafe-inline' ) . ', <b>0</b>: ' . esc_html__( 'disabled', 'no-unsafe-inline' )
			. '</pre>'
			. '<p>'
			. esc_html__( 'Adds the require-trusted-types-for directive to your CSP (with value \'script\').', 'no-unsafe-inline' )
			. '</p>'
			. '<pre>'
			. '<hr>'
			. '<i>' . esc_html__( 'Option name', 'no-unsafe-inline' ) . '</i>: <b>use_trusted-types</b><br>'
			. '<i>' . esc_html__( 'Option values', 'no-unsafe-inline' ) . '</i>: <b>1</b>: ' . esc_html__( 'enabled', 'no-unsafe-inline' ) . ', <b>0</b>: ' . esc_html__( 'disabled', 'no-unsafe-inline' )
			. '</pre>'
			. '<p>'
			. esc_html__( 'Adds the trusted-types directive to your CSP.', 'no-unsafe-inline' )
			. '</p>'
			. '<hr>'
			. '<pre>'
			. '<i>' . esc_html__( 'Option name', 'no-unsafe-inline' ) . '</i>: <b>trusted-types</b><br>'
			. '<i>' . esc_html__( 'Option values', 'no-unsafe-inline' ) . '</i>: <a href="https://www.w3.org/TR/trusted-types/#tt-expression" target="_blank" rel="noopener noreferrer"><b>tt-expression</b></a> = tt-policy-name  / tt-keyword / tt-wildcard'
			. '</pre>'
			. '<p>'
			. esc_html__( 'The expression used as a value for the trusted-types directive.', 'no-unsafe-inline' )
			. '</p>'
			. '<p>'
			. esc_html__( 'You can use the checkboxes to write a trusted-types expression (policy names and keywords separated by spaces).', 'no-unsafe-inline' )
			. '</p>'
			. '<hr>'

			. esc_html__( 'Value used in the directory .', 'no-unsafe-inline' )
			. '</p>';
		$content['nunil-logs']              = '<h1>' . esc_html__( 'Log', 'no-unsafe-inline' ) . '</h1>'
			. '<pre>'
			. '<i>' . esc_html__( 'Option name', 'no-unsafe-inline' ) . '</i>: <b>log_driver</b><br>'
			. '<i>' . esc_html__( 'Option values', 'no-unsafe-inline' ) . '</i>: <b>db</b>: ' . esc_html__( 'Log to database', 'no-unsafe-inline' ) . ', <b>errorlog</b>: ' . esc_html__( 'PHP error_log()', 'no-unsafe-inline' )
			. '</pre>'
			. '<p>'
			. esc_html__( 'Choose here if to allow the plugin to write log messages to the database.', 'no-unsafe-inline' )
			. '</p>'
			. '<hr>'
			. '<pre>'
			. '<i>' . esc_html__( 'Option name', 'no-unsafe-inline' ) . '</i>: <b>log_level</b><br>'
			. '<i>' . esc_html__( 'Option values', 'no-unsafe-inline' ) . '</i>: <b>debug</b> (0), <b>info</b> (1), <b>warning</b> (2), <b>error</b> (3)  ' . esc_html__( 'Log level to record', 'no-unsafe-inline' )
			. '</pre>'
			. '<p>'
			. esc_html__( 'Select logs level to record in the database or to report by error_log().', 'no-unsafe-inline' )
			. '</p>';
		$content['nunil-violations-report'] = '<h1>' . esc_html__( 'Violations report', 'no-unsafe-inline' ) . '</h1>'
			. '<pre>'
			. '<i>' . esc_html__( 'Option name', 'no-unsafe-inline' ) . '</i>: <b>use_reports</b><br>'
			. '<i>' . esc_html__( 'Option values', 'no-unsafe-inline' ) . '</i>: <b>1</b>: ' . esc_html__( 'enabled', 'no-unsafe-inline' ) . ', <b>0</b>: ' . esc_html__( 'disabled', 'no-unsafe-inline' )
			. '</pre>'
			. esc_html__( 'In this section you can add endpoints where to report captured violation.', 'no-unsafe-inline' )
			. '</p>'
			. '<p>'
			. esc_html__( 'The plugin can add both a report-uri and a report-to directive.', 'no-unsafe-inline' )
			. '</p>'
			. '<hr>'
			. '<pre>'
			. '<i>' . esc_html__( 'Option name', 'no-unsafe-inline' ) . '</i>: <b>use_report-uri</b><br>'
			. '<i>' . esc_html__( 'Option values', 'no-unsafe-inline' ) . '</i>: <b>1</b>: ' . esc_html__( 'enabled', 'no-unsafe-inline' ) . ', <b>0</b>: ' . esc_html__( 'disabled', 'no-unsafe-inline' )
			. '</pre>'
			. '<p>'
			. esc_html__( 'The plugin will add a report-uri directive in the CSP.', 'no-unsafe-inline' )
			. '</p>'
			. '<p>'
			. esc_html__( 'This directive is deprecated, and should be used only for compatibility reasons.', 'no-unsafe-inline' )
			. '</p>'
			. '<p>'
			. esc_html__( 'The report-to directive is intended to replace report-uri, and in browsers that support report-to, the report-uri directive is ignored.', 'no-unsafe-inline' )
			. '</p>'
			. '<hr>'
			. '<pre>'
			. '<i>' . esc_html__( 'Option name', 'no-unsafe-inline' ) . '</i>: <b>use_report-to</b><br>'
			. '<i>' . esc_html__( 'Option values', 'no-unsafe-inline' ) . '</i>: <b>1</b>: ' . esc_html__( 'enabled', 'no-unsafe-inline' ) . ', <b>0</b>: ' . esc_html__( 'disabled', 'no-unsafe-inline' )
			. '</pre>'
			. '<p>'
			. esc_html__( 'The plugin will add a report-to directive in the CSP.', 'no-unsafe-inline' )
			. '</p>'
			. '<p>'
			. esc_html__( 'The report-to directive should be used in conjunction with the Reporting-Endpoints response HTTP header.', 'no-unsafe-inline' )
			. '</p>'
			. '<p>'
			. esc_html__( 'The documents that the scripts of a page create as blob: URLs (for example the canvas and the block previews of the block editor) inherit the policy of the page, but not its Reporting-Endpoints header: with report-to the browsers send no report for their violations, and ignore report-uri. To receive also these reports use only report-uri. While capturing, the plugin sends the reports to its internal endpoint with report-uri only, for this reason.', 'no-unsafe-inline' )
			. '</p>'
			. '<hr>'
			. '<pre>'
			. '<i>' . esc_html__( 'Option name', 'no-unsafe-inline' ) . '</i>: <b>group_name</b><br>'
			. '<i>' . esc_html__( 'Option values', 'no-unsafe-inline' ) . '</i>: <a href="https://datatracker.ietf.org/doc/html/rfc9110#section-5.6.2" target="_blank" rel="noopener noreferrer"><b>string (token)</b></a>: ' . esc_html__( 'a token that associates a name with the reporting endpoint', 'no-unsafe-inline' )
			. '</pre>'
			. '<p>'
			. esc_html__( 'In Report-To JSON object the plugin will add all endpoints in one group.', 'no-unsafe-inline' )
			. '<br>'
			. esc_html__( 'In Reporting-Endpoints this value will be used for the first endpoint of the list.', 'no-unsafe-inline' )
			. '</p>'
			. '<p>'
			. esc_html__( 'The report-to directive names only one endpoint of Reporting-Endpoints: with more endpoints, the browsers that use Reporting-Endpoints send the reports only to the first one (the plugin adds it again with this name, if no endpoint has it). The other endpoints receive the reports only through report-uri and Report-To.', 'no-unsafe-inline' )
			. '</p>'
			. '<p>'
			. esc_html__( 'This token is used as value for report-to directive in Content-Security-Policy HTTP header.', 'no-unsafe-inline' )
			. '</p>'
			. '<p>'
			. esc_html__( 'If no value will be specified, the plugin will use \'csp-endpoint\' as a default one.', 'no-unsafe-inline' )
			. '<br>'
			. esc_html__( 'The group name and the names of the endpoints can have only lowercase letters, digits and _ - . * and have to begin with a letter (a name that is not valid makes the whole Reporting-Endpoints header not valid): when saving, upper case letters are lowered and the other characters become -; duplicated names of endpoints get -2, -3…', 'no-unsafe-inline' )
			. '</p>'
			. '<hr>'
			. '<pre>'
			. '<i>' . esc_html__( 'Option name', 'no-unsafe-inline' ) . '</i>: <b>add_Reporting-Endpoints</b><br>'
			. '<i>' . esc_html__( 'Option values', 'no-unsafe-inline' ) . '</i>: <b>1</b>: ' . esc_html__( 'enabled', 'no-unsafe-inline' ) . ', <b>0</b>: ' . esc_html__( 'disabled', 'no-unsafe-inline' )
			. '</pre>'
			. '<p>'
			. esc_html__( 'The plugin will add a Reporting-Endpoints HTTP response header field.', 'no-unsafe-inline' )
			. '</p>'
			. '<p>'
			. esc_html__( 'In this header field each endpoint needs to be identificated with a name and an url.', 'no-unsafe-inline' )
			. '<br>'
			. esc_html__( 'The plugin accepts only https as protocol for the URL, and http only if URL is localhost.', 'no-unsafe-inline' )
			. '<br>'
			. esc_html__( 'Endpoints\' names has to be unique ascii short strings.', 'no-unsafe-inline' )
			. '</p>'
			. '<hr>'
			. '<pre>'
			. '<i>' . esc_html__( 'Option name', 'no-unsafe-inline' ) . '</i>: <b>add_Report-To</b><br>'
			. '<i>' . esc_html__( 'Option values', 'no-unsafe-inline' ) . '</i>: <b>1</b>: ' . esc_html__( 'enabled', 'no-unsafe-inline' ) . ', <b>0</b>: ' . esc_html__( 'disabled', 'no-unsafe-inline' )
			. '</pre>'
			. '<p>'
			. esc_html__( 'The plugin will add a Report-To HTTP response header field.', 'no-unsafe-inline' )
			. '</p>'
			. '<p><u>'
			. esc_html__( 'This is a non standard, retired, legacy feature.', 'no-unsafe-inline' ) . '</u>'
			. '<br>'
			. esc_html__( 'Endpoints should be in a group and they need a max-age value to define the reporting endpoint\'s lifetime in seconds.', 'no-unsafe-inline' )
			. '</p>'
			. '<p>'
			. esc_html__( 'The Reporting-Endpoints is included in Reporting API v.1 and should be used instead of the legacy Report-To header, proposed in Reporting API v.0', 'no-unsafe-inline' )
			. '</p>'
			. '<hr>'
			. '<pre>'
			. '<i>' . esc_html__( 'Option name', 'no-unsafe-inline' ) . '</i>: <b>max_age</b><br>'
			. '<i>' . esc_html__( 'Option values', 'no-unsafe-inline' ) . '</i>: <b>integer</b>: ' . esc_html__( 'defines the reporting endpoint\'s lifetime, as a non-negative integer number of seconds', 'no-unsafe-inline' )
			. '</pre>'
			. '<p>'
			. esc_html__( 'The plugin will use the same value for all endpoints.', 'no-unsafe-inline' )
			. '</p>'
			. '<p>'
			. esc_html__( 'This value is used only if the Report-To response HTTP header is set.', 'no-unsafe-inline' )
			. '</p>'
			. '<p>'
			. '<hr>'
			. '<pre>'
			. '<i>' . esc_html__( 'Option name', 'no-unsafe-inline' ) . '</i>: <b>endpoints</b><br>'
			. '<i>' . esc_html__( 'Option values', 'no-unsafe-inline' ) . '</i>: <b>array{url: string, name: string}</b>: ' . esc_html__( 'defines the reporting endpoints', 'no-unsafe-inline' )
			. '</pre>'
			. '<p>'
			. esc_html__( 'In Reporting-Endpoints HTTP response header field each endpoint needs a unique name.', 'no-unsafe-inline' )
			. '</p>'
			. '<p>'
			. esc_html__( 'This list is used both in the Report-To and in the Reporting-Endpoints response HTTP header fields.', 'no-unsafe-inline' )
			. '</p>'
			. '<hr>'
			. '<pre>'
			. '<i>' . esc_html__( 'Option name', 'no-unsafe-inline' ) . '</i>: <b>violation_reports_per_minute</b><br>'
			. '<i>' . esc_html__( 'Option values', 'no-unsafe-inline' ) . '</i>: <b>int</b>: ' . esc_html__( 'requests a minute, from 0 (no limit) to 100000; default 300', 'no-unsafe-inline' )
			. '</pre>'
			. '<p>'
			. esc_html__( 'While the capture is enabled, the plugin receives the violation reports of the browsers at a public address of the site. This option sets how many requests with reports are accepted in a minute from each IP address; IPv6 addresses are counted by their /64 network, as a single host usually has a whole /64. The next requests receive the HTTP status 429 until the minute ends.', 'no-unsafe-inline' )
			. '</p>'
			. '<p>'
			. esc_html__( 'The address is the one seen by the web server (REMOTE_ADDR): behind a reverse proxy or a CDN all visitors share the address of the proxy, and so the limit. The best solution is to configure the web server so that REMOTE_ADDR is the address of the visitor (mod_remoteip for Apache, the real_ip module for nginx, or the settings of the host or of the CDN): it is then right for the whole site. Otherwise you can set a higher limit (the filter no_unsafe_inline_violation_reports_per_minute receives this value and can change it), or return the address of the visitor with the filter no_unsafe_inline_violation_report_client.', 'no-unsafe-inline' )
			. '</p>'
			. '<p>'
			. esc_html__( 'Headers as X-Forwarded-For are never used by the plugin: clients can write them, and a client that changes them at every request would have a new limit every time. Read them in the filter only when REMOTE_ADDR is the address of your proxy, and take the address added by the proxy (the last one of X-Forwarded-For).', 'no-unsafe-inline' )
			. '</p>'
			. '<hr>'
			. '<p>'
			. sprintf(
				// translators: %s is the link to a paragraph in CSP3 specifications.
				esc_html__( 'Read %s for info about reporting directives.', 'no-unsafe-inline' ),
				'<a href="https://www.w3.org/TR/CSP3/#directive-report-to" target="_blank" rel="noopener noreferrer">https://www.w3.org/TR/CSP3/#directive-report-to</a>'
			)
			. '</p>'
			. '<p>'
			. '<b>' . esc_html__( 'Remember to save options after you added or removed report urls.', 'no-unsafe-inline' ) . '</b>'
			. '</p>';
		$content['nunil-deactivation'] = '<h1>' . esc_html__( 'Deactivation options', 'no-unsafe-inline' ) . '</h1>'
			. '<pre>'
			. '<i>' . esc_html__( 'Option name', 'no-unsafe-inline' ) . '</i>: <b>remove_tables</b><br>'
			. '<i>' . esc_html__( 'Option values', 'no-unsafe-inline' ) . '</i>: <b>1</b>: ' . esc_html__( 'enabled', 'no-unsafe-inline' ) . ', <b>0</b>: ' . esc_html__( 'disabled', 'no-unsafe-inline' )
			. '</pre>'
			. '<pre>'
			. '<i>' . esc_html__( 'Option name', 'no-unsafe-inline' ) . '</i>: <b>remove_options</b><br>'
			. '<i>' . esc_html__( 'Option values', 'no-unsafe-inline' ) . '</i>: <b>1</b>: ' . esc_html__( 'enabled', 'no-unsafe-inline' ) . ', <b>0</b>: ' . esc_html__( 'disabled', 'no-unsafe-inline' )
			. '</pre>'
			. esc_html__( 'If no option is selected, no data will be removed from the database upon plugin deactivation.', 'no-unsafe-inline' )
			. '</p>'
			. '<p>'
			. esc_html__( 'Here you can select if you want options or tables to be removed upon deactivation.', 'no-unsafe-inline' )
			. '</p>'
			. '<p>'
			. esc_html__( 'These options will be honored only on single site activation. No data will be removed on network deactivation.', 'no-unsafe-inline' )
			. '</p>';

		if ( ! empty( $content[ $name ] ) ) {
			return $content[ $name ];
		} else {
			return '';
		}
	}

	/**
	 * Sets the help sidebar
	 *
	 * @since 1.0.0
	 * @access public
	 * @return void
	 */
	public function sidebar(): void {
		$content  = '<p><strong>' . __( 'For more information:', 'no-unsafe-inline' ) . '</strong></p>';
		$content .= sprintf( '<p><a href="%s" target="_blank" rel="noopener noreferrer">', 'https://wordpress.org/plugins/no-unsafe-inline/' ) . __( 'Plugin page on WordPress.org', 'no-unsafe-inline' ) . '</a></p>';
		$content .= sprintf( '<p><a href="%s" target="_blank" rel="noopener noreferrer">', 'https://wordpress.org/support/plugin/no-unsafe-inline/' ) . __( 'Support forum', 'no-unsafe-inline' ) . '</a></p>';
		$content .= sprintf( '<p><a href="%s" target="_blank" rel="noopener noreferrer">', 'https://github.com/MocioF/No-unsafe-inline' ) . __( 'Code page on GitHub', 'no-unsafe-inline' ) . '</a></p>';
		$content .= sprintf( '<p><a href="%s" target="_blank" rel="noopener noreferrer">', 'https://github.com/MocioF/No-unsafe-inline/issues' ) . __( 'Report issues', 'no-unsafe-inline' ) . '</a></p>';
		$this->screen->set_help_sidebar( $content );
	}
}
