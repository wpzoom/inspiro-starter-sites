<?php
/**
 * "Make it yours": the steps left after an AI demo is generated.
 *
 * The generator knows what it made — sample or real-business content, the
 * placeholders it left, the stock photos, sample posts and projects, the
 * contact form, the footer — so the list only shows what applies to this
 * demo, most important first. Steps that can be checked tick themselves
 * (a logo is set, no placeholders left, no stock photo still in use); the
 * others are ticked by hand. State is kept on the demo's record.
 *
 * @package Inspiro_Starter_Sites
 */

namespace Inspiro\Starter_Sites\Ai;

use Inspiro\Starter_Sites\Helpers;

// Exit if accessed directly.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class NextSteps {

	/**
	 * Open steps shown before "Show more".
	 */
	const VISIBLE = 4;

	/**
	 * Hook the AJAX actions.
	 */
	public static function init() {
		add_action( 'wp_ajax_inspiro_starter_sites_ai_next_steps', array( __CLASS__, 'ajax_list' ) );
		add_action( 'wp_ajax_inspiro_starter_sites_ai_next_step', array( __CLASS__, 'ajax_update' ) );
	}

	/**
	 * The latest AI demo: [ plan_id, record ], or null.
	 *
	 * @return array|null
	 */
	private static function latest_demo() {
		$demos = get_option( AiDemoGenerator::DEMOS_OPTION, array() );
		if ( ! is_array( $demos ) || ! $demos ) {
			return null;
		}
		$plan_id = (string) array_key_last( $demos );
		$record  = end( $demos );

		return is_array( $record ) ? array( $plan_id, $record ) : null;
	}

	/**
	 * Generated posts of one type for a demo.
	 *
	 * @param string $plan_id   Demo plan ID.
	 * @param string $post_type Post type.
	 * @return int[]
	 */
	private static function demo_posts( $plan_id, $post_type ) {
		if ( ! post_type_exists( $post_type ) ) {
			return array();
		}

		return array_map(
			'intval',
			get_posts(
				array(
					'post_type'   => $post_type,
					'post_status' => array( 'publish', 'draft', 'pending', 'private', 'future', 'inherit' ),
					'numberposts' => -1,
					'fields'      => 'ids',
					'meta_key'    => AiDemoGenerator::GENERATED_META_KEY, // phpcs:ignore WordPress.DB.SlowDBQuery
					'meta_value'  => $plan_id, // phpcs:ignore WordPress.DB.SlowDBQuery
				)
			)
		);
	}

	/**
	 * Bracketed placeholders the generator left for the owner ([Phone],
	 * [Opening hours]), with the first page that still has one.
	 *
	 * @param int[]  $page_ids    Demo pages.
	 * @param string $widget_text Footer widget content.
	 * @return array [ count, first page ID or 0 ]
	 */
	private static function placeholders( array $page_ids, $widget_text ) {
		$count = 0;
		$first = 0;
		$find  = static function ( $content ) {
			// Block comments carry JSON attributes, not visible text.
			$text = preg_replace( '/<!--.*?-->/s', '', (string) $content );
			if ( ! preg_match_all( '/\[([^\[\]\n<>]{2,40})\]/u', wp_strip_all_tags( $text ), $m ) ) {
				return 0;
			}
			$n = 0;
			foreach ( $m[1] as $inner ) {
				$tag = strtolower( strtok( trim( $inner ), " =\t" ) );
				if ( '/' === substr( $inner, 0, 1 ) || shortcode_exists( $tag ) ) {
					continue;
				}
				$n++;
			}
			return $n;
		};

		foreach ( $page_ids as $id ) {
			$n = $find( get_post_field( 'post_content', $id ) );
			if ( $n && ! $first ) {
				$first = $id;
			}
			$count += $n;
		}
		$count += $find( $widget_text );

		return array( $count, $first );
	}

	/**
	 * Content of the demo's footer widgets.
	 *
	 * @param array $record Demo record.
	 * @return string
	 */
	private static function widget_text( array $record ) {
		$blocks = get_option( 'widget_block', array() );
		$text   = '';
		foreach ( isset( $record['widgets'] ) ? (array) $record['widgets'] : array() as $widget_id ) {
			if ( preg_match( '/^block-(\d+)$/', (string) $widget_id, $m ) && isset( $blocks[ (int) $m[1] ]['content'] ) ) {
				$text .= "\n" . $blocks[ (int) $m[1] ]['content'];
			}
		}
		return $text;
	}

	/**
	 * The steps for a demo, most important open step first.
	 *
	 * @param string $plan_id Demo plan ID.
	 * @param array  $record  Demo record.
	 * @return array[] Each: id, title, text, action, url, done, auto.
	 */
	public static function steps( $plan_id, array $record ) {
		$manual   = isset( $record['steps_done'] ) ? (array) $record['steps_done'] : array();
		$mode     = isset( $record['content_mode'] ) ? (string) $record['content_mode'] : '';
		$pages    = self::demo_posts( $plan_id, 'page' );
		$widgets  = self::widget_text( $record );
		$steps    = array();
		$add      = static function ( $id, $priority, $title, $text, $action, $url, $done, $auto ) use ( &$steps, $manual ) {
			$steps[] = array(
				'id'       => $id,
				'priority' => $priority,
				'title'    => $title,
				'text'     => $text,
				'action'   => $action,
				'url'      => $url,
				'done'     => $auto ? (bool) $done : in_array( $id, $manual, true ),
				'auto'     => $auto,
			);
		};
		$return   = rawurlencode( admin_url( 'themes.php?page=inspiro-starter-sites' ) );

		// Pages kept as drafts (the owner chose to keep their own homepage).
		$drafts = array_filter(
			$pages,
			static function ( $id ) {
				return 'draft' === get_post_status( $id );
			}
		);
		if ( $drafts ) {
			$add(
				'publish',
				100,
				__( 'Publish your new pages', 'inspiro-starter-sites' ),
				/* translators: %d: number of draft pages */
				sprintf( _n( '%d page is still a draft.', '%d pages are still drafts.', count( $drafts ), 'inspiro-starter-sites' ), count( $drafts ) ),
				__( 'Review', 'inspiro-starter-sites' ),
				admin_url( 'edit.php?post_type=page&post_status=draft' ),
				false,
				true
			);
		}

		// Placeholders left for the owner's details.
		list( $placeholder_count, $placeholder_page ) = self::placeholders( $pages, $widgets );
		if ( $placeholder_count || 'real' === $mode ) {
			$add(
				'placeholders',
				95,
				__( 'Fill in your details', 'inspiro-starter-sites' ),
				$placeholder_count
					/* translators: %d: number of placeholders like [Phone] */
					? sprintf( _n( '%d placeholder such as [Phone] is waiting for your real details.', '%d placeholders such as [Phone] are waiting for your real details.', $placeholder_count, 'inspiro-starter-sites' ), $placeholder_count )
					: __( 'Every placeholder has been filled in.', 'inspiro-starter-sites' ),
				__( 'Edit', 'inspiro-starter-sites' ),
				$placeholder_page ? get_edit_post_link( $placeholder_page, 'raw' ) : admin_url( 'widgets.php' ),
				0 === $placeholder_count,
				true
			);
		}

		// Logo and site name: the header shows the site title until a logo is set.
		$add(
			'logo',
			90,
			__( 'Add your logo and site name', 'inspiro-starter-sites' ),
			__( 'The header shows your site title until you upload a logo.', 'inspiro-starter-sites' ),
			__( 'Customize', 'inspiro-starter-sites' ),
			admin_url( 'customize.php?autofocus[section]=title_tagline&return=' . $return ),
			has_custom_logo(),
			true
		);

		// Stock photos still in use on the demo's pages.
		$photos = self::demo_posts( $plan_id, 'attachment' );
		if ( $photos ) {
			$used = array();
			foreach ( $pages as $id ) {
				if ( preg_match_all( '/wp-image-(\d+)|"id":(\d+)/', (string) get_post_field( 'post_content', $id ), $m ) ) {
					foreach ( array_merge( $m[1], $m[2] ) as $found ) {
						if ( '' !== $found ) {
							$used[ (int) $found ] = true;
						}
					}
				}
			}
			$in_use = count( array_intersect( $photos, array_keys( $used ) ) );
			$add(
				'photos',
				'real' === $mode ? 88 : 80,
				__( 'Swap in your own photos', 'inspiro-starter-sites' ),
				$in_use
					/* translators: %d: number of stock photos */
					? sprintf( _n( '%d stock photo is still on your pages.', '%d stock photos are still on your pages.', $in_use, 'inspiro-starter-sites' ), $in_use )
					: __( 'No stock photos left on your pages.', 'inspiro-starter-sites' ),
				__( 'Edit pages', 'inspiro-starter-sites' ),
				admin_url( 'edit.php?post_type=page' ),
				0 === $in_use,
				true
			);
		}

		// Sample contact details in the footer (sample-content demos).
		if ( 'real' !== $mode && '' !== trim( $widgets ) ) {
			$add(
				'footer',
				75,
				__( 'Put your contact details in the footer', 'inspiro-starter-sites' ),
				__( 'The footer shows a sample email, phone and address.', 'inspiro-starter-sites' ),
				__( 'Edit footer', 'inspiro-starter-sites' ),
				admin_url( 'widgets.php' ),
				false,
				false
			);
		}

		// Social icons that link to a network's homepage, not a profile.
		if ( preg_match_all( '/<!-- wp:social-link \{[^}]*"url":"([^"]+)"/', $widgets, $m ) ) {
			$generic = 0;
			foreach ( $m[1] as $url ) {
				$path = trim( (string) wp_parse_url( $url, PHP_URL_PATH ), '/' );
				if ( '' === $path || '#' === $url ) {
					$generic++;
				}
			}
			$add(
				'social',
				70,
				__( 'Link your social profiles', 'inspiro-starter-sites' ),
				$generic
					/* translators: %d: number of social icons */
					? sprintf( _n( '%d social icon still points to the network’s homepage.', '%d social icons still point to the network’s homepage.', $generic, 'inspiro-starter-sites' ), $generic )
					: __( 'Your social icons link to your profiles.', 'inspiro-starter-sites' ),
				__( 'Edit footer', 'inspiro-starter-sites' ),
				admin_url( 'widgets.php' ),
				0 === $generic,
				true
			);
		}

		// The contact form: where its messages go.
		foreach ( $pages as $id ) {
			if ( preg_match( '/<!-- wp:wpzoom-forms\/form-block \{"formId":"?(\d+)/', (string) get_post_field( 'post_content', $id ), $m ) && get_post( (int) $m[1] ) ) {
				$add(
					'form',
					65,
					__( 'Choose where form messages go', 'inspiro-starter-sites' ),
					__( 'Check the email address that receives your contact form.', 'inspiro-starter-sites' ),
					__( 'Open form', 'inspiro-starter-sites' ),
					get_edit_post_link( (int) $m[1], 'raw' ),
					false,
					false
				);
				break;
			}
		}

		// Sample blog posts (placeholder text).
		$posts = isset( $record['posts'] ) ? array_filter( array_map( 'intval', (array) $record['posts'] ), 'get_post' ) : array();
		if ( $posts ) {
			$sample = 0;
			foreach ( $posts as $id ) {
				if ( false !== stripos( (string) get_post_field( 'post_content', $id ), 'lorem ipsum' ) ) {
					$sample++;
				}
			}
			$add(
				'posts',
				60,
				__( 'Write your first posts', 'inspiro-starter-sites' ),
				$sample
					/* translators: %d: number of sample posts */
					? sprintf( _n( '%d sample post still has placeholder text.', '%d sample posts still have placeholder text.', $sample, 'inspiro-starter-sites' ), $sample )
					: __( 'Your posts have your own text.', 'inspiro-starter-sites' ),
				__( 'Posts', 'inspiro-starter-sites' ),
				admin_url( 'edit.php' ),
				0 === $sample,
				true
			);
		}

		// Sample portfolio projects never edited since the demo made them.
		$projects = self::demo_posts( $plan_id, 'portfolio_item' );
		if ( $projects ) {
			$untouched = 0;
			foreach ( $projects as $id ) {
				if ( get_post_field( 'post_modified_gmt', $id ) === get_post_field( 'post_date_gmt', $id ) ) {
					$untouched++;
				}
			}
			$add(
				'portfolio',
				60,
				__( 'Show your own projects', 'inspiro-starter-sites' ),
				$untouched
					/* translators: %d: number of sample projects */
					? sprintf( _n( '%d sample project is waiting for your work.', '%d sample projects are waiting for your work.', $untouched, 'inspiro-starter-sites' ), $untouched )
					: __( 'Your projects have been edited.', 'inspiro-starter-sites' ),
				__( 'Projects', 'inspiro-starter-sites' ),
				admin_url( 'edit.php?post_type=portfolio_item' ),
				0 === $untouched,
				true
			);
		}

		// WPZOOM AI Connect: let Claude or ChatGPT do the rest of this list. Done once an AI has used the site.
		if ( Helpers::ai_connect_supported() && class_exists( 'WPZOOM_AI_Connect_Installer' ) ) {
			$aic_state = \WPZOOM_AI_Connect_Installer::state();
			if ( 'active' === $aic_state || \WPZOOM_AI_Connect_Installer::can_act() ) {
				$add(
					'ai',
					90,
					__( 'Let your AI do the rest', 'inspiro-starter-sites' ),
					'active' === $aic_state
						? __( 'Connect Claude or ChatGPT, then ask it to put in your details, photos and posts.', 'inspiro-starter-sites' )
						: __( 'Install the free WPZOOM AI Connect plugin, then ask Claude or ChatGPT to put in your details, photos and posts.', 'inspiro-starter-sites' ),
					__( 'Connect your AI', 'inspiro-starter-sites' ),
					'active' === $aic_state ? \WPZOOM_AI_Connect_Installer::url( 'inspiro-starter-sites-ai-demo' ) : '',
					'active' === $aic_state && (int) get_option( 'wpzoom_ai_connect_last_ai_call', 0 ) > 0,
					true
				);
			}
		}

		// Colours and fonts.
		$add(
			'design',
			40,
			__( 'Fine-tune colours and fonts', 'inspiro-starter-sites' ),
			__( 'Match them to your brand in the Customizer.', 'inspiro-starter-sites' ),
			__( 'Customize', 'inspiro-starter-sites' ),
			admin_url( 'customize.php?return=' . $return ),
			false,
			false
		);

		// Open steps first, by importance; finished ones after.
		usort(
			$steps,
			static function ( $a, $b ) {
				if ( $a['done'] !== $b['done'] ) {
					return $a['done'] ? 1 : -1;
				}
				return $b['priority'] - $a['priority'];
			}
		);

		return $steps;
	}

	/**
	 * The list's markup, or '' when there is no demo, it was dismissed or
	 * every step is done.
	 *
	 * @param string $context 'panel' (admin page) or 'modal' (success step).
	 * @return string
	 */
	public static function render( $context = 'panel' ) {
		$demo = self::latest_demo();
		if ( ! $demo || ( 'panel' === $context && ! empty( $demo[1]['steps_dismissed'] ) ) ) {
			return '';
		}
		list( $plan_id, $record ) = $demo;
		if ( ! self::demo_posts( $plan_id, 'page' ) ) {
			return '';
		}

		$steps = self::steps( $plan_id, $record );
		$open  = count(
			array_filter(
				$steps,
				static function ( $s ) {
					return ! $s['done'];
				}
			)
		);
		if ( ! $open && 'panel' === $context ) {
			return '';
		}

		ob_start();
		?>
		<div class="iss-ai-nextsteps iss-ai-nextsteps--<?php echo esc_attr( $context ); ?> js-iss-ai-nextsteps" data-context="<?php echo esc_attr( $context ); ?>">
			<?php if ( 'panel' === $context ) : ?>
				<button type="button" class="iss-ai-nextsteps__dismiss js-iss-ai-nextsteps-dismiss" aria-label="<?php esc_attr_e( 'Hide this list', 'inspiro-starter-sites' ); ?>">&times;</button>
			<?php endif; ?>
			<h4 class="iss-ai-nextsteps__title">
				<?php
				echo esc_html(
					'' !== (string) ( isset( $record['site_title'] ) ? $record['site_title'] : '' ) && 'panel' === $context
						/* translators: %s: AI demo site title */
						? sprintf( __( 'Make “%s” yours', 'inspiro-starter-sites' ), $record['site_title'] )
						: __( 'Make it yours', 'inspiro-starter-sites' )
				);
				?>
				<span class="iss-ai-nextsteps__count">
					<?php
					/* translators: 1: steps done, 2: total steps */
					echo esc_html( sprintf( __( '%1$d of %2$d done', 'inspiro-starter-sites' ), count( $steps ) - $open, count( $steps ) ) );
					?>
				</span>
			</h4>
			<ol class="iss-ai-nextsteps__list">
				<?php
				$shown = 0;
				foreach ( $steps as $step ) :
					$hidden = ! $step['done'] && $shown >= self::VISIBLE;
					if ( ! $step['done'] ) {
						$shown++;
					}
					$classes = 'iss-ai-nextsteps__item' . ( $step['done'] ? ' is-done' : '' ) . ( $hidden || $step['done'] ? ' is-more' : '' );
					?>
					<li class="<?php echo esc_attr( $classes ); ?>"<?php echo $hidden || $step['done'] ? ' hidden' : ''; ?>>
						<?php if ( $step['auto'] ) : ?>
							<span class="iss-ai-nextsteps__check" aria-hidden="true"><?php echo $step['done'] ? '&#10003;' : ''; ?></span>
						<?php else : ?>
							<input type="checkbox" class="iss-ai-nextsteps__check iss-ai-nextsteps__toggle js-iss-ai-nextstep-toggle" value="<?php echo esc_attr( $step['id'] ); ?>"<?php checked( $step['done'] ); ?> aria-label="<?php echo esc_attr( sprintf( /* translators: %s: step title */ __( 'Mark “%s” as done', 'inspiro-starter-sites' ), $step['title'] ) ); ?>">
						<?php endif; ?>
						<span class="iss-ai-nextsteps__body">
							<strong class="iss-ai-nextsteps__name"><?php echo esc_html( $step['title'] ); ?></strong>
							<span class="iss-ai-nextsteps__text"><?php echo esc_html( $step['text'] ); ?></span>
						</span>
						<?php if ( ! $step['done'] && 'ai' === $step['id'] && ! $step['url'] ) : ?>
							<span class="iss-ai-nextsteps__action"><?php Helpers::ai_connect_button( 'button' ); ?></span>
						<?php elseif ( ! $step['done'] && $step['url'] ) : ?>
							<a class="button iss-ai-nextsteps__action" href="<?php echo esc_url( $step['url'] ); ?>"<?php echo 'modal' === $context ? ' target="_blank" rel="noopener"' : ''; ?>><?php echo esc_html( $step['action'] ); ?></a>
						<?php endif; ?>
					</li>
				<?php endforeach; ?>
			</ol>
			<?php
			$more = count( $steps ) - min( $open, self::VISIBLE );
			if ( $more > 0 ) :
				?>
				<button type="button" class="button-link iss-ai-nextsteps__more js-iss-ai-nextsteps-more">
					<?php
					/* translators: %d: number of further steps */
					echo esc_html( sprintf( _n( 'Show %d more', 'Show %d more', $more, 'inspiro-starter-sites' ), $more ) );
					?>
				</button>
			<?php endif; ?>
		</div>
		<?php
		return (string) ob_get_clean();
	}

	/**
	 * AJAX: the list's markup.
	 */
	public static function ajax_list() {
		Helpers::verify_ajax_call();
		$context = isset( $_POST['context'] ) && 'modal' === $_POST['context'] ? 'modal' : 'panel'; // phpcs:ignore WordPress.Security.NonceVerification
		wp_send_json_success( array( 'html' => self::render( $context ) ) );
	}

	/**
	 * AJAX: tick or untick a manual step, or hide the list.
	 */
	public static function ajax_update() {
		Helpers::verify_ajax_call();

		$demos = get_option( AiDemoGenerator::DEMOS_OPTION, array() );
		$demo  = self::latest_demo();
		if ( ! $demo ) {
			wp_send_json_error();
		}
		list( $plan_id, $record ) = $demo;

		// phpcs:disable WordPress.Security.NonceVerification -- verified in verify_ajax_call().
		if ( ! empty( $_POST['dismiss'] ) ) {
			$record['steps_dismissed'] = true;
		} else {
			$step = isset( $_POST['step'] ) ? sanitize_key( wp_unslash( $_POST['step'] ) ) : '';
			$done = ! empty( $_POST['done'] );
			$list = isset( $record['steps_done'] ) ? (array) $record['steps_done'] : array();
			$list = array_values( array_diff( $list, array( $step ) ) );
			if ( $done && '' !== $step ) {
				$list[] = $step;
			}
			$record['steps_done'] = $list;
		}
		$context = isset( $_POST['context'] ) && 'modal' === $_POST['context'] ? 'modal' : 'panel';
		// phpcs:enable

		$demos[ $plan_id ] = $record;
		update_option( AiDemoGenerator::DEMOS_OPTION, $demos, false );

		wp_send_json_success( array( 'html' => self::render( $context ) ) );
	}
}
