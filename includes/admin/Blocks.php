<?php
namespace ShapeBlock\Admin;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
class Blocks {
    /**
     * The blocks a new install starts with switched on; the rest are off until
     * they are switched on in ShapeBlock > Blocks. (Row needs Column.)
     */
    const STARTER = array( 'layout-row', 'column', 'heading', 'paragraph', 'button', 'icon-box' );

    /**
     * How a block with no saved on/off state is treated: 'starter' on a new
     * install (only the STARTER blocks on), 'all' on a site that used ShapeBlock
     * before this choice existed, so nothing it uses is switched off.
     */
    const DEFAULTS_OPTION = 'shapeblock_default_blocks';

    public static function instance() {
        static $instance = null;
        if ( null === $instance ) {
            $instance = new self();
        }
        return $instance;
    }

    public function get_blocks() {
        $blocks = [
            [
                'title'       => __( 'Post Grid', 'shapeblock' ),
                'id'        => 'post-grid',
                'description' => __( 'Posts in a customizable grid.', 'shapeblock' ),
                'iconClass'   => 'shapeblock-icon-post-grid',
            ],
            [
                'title'       => __( 'Post List', 'shapeblock' ),
                'id'          => 'post-list',
                'description' => __( 'Your latest posts as a simple list, with thumbnails, dates and categories.', 'shapeblock' ),
                'iconClass'   => 'shapeblock-icon-post-grid',
            ],
             [
                'title'       => __( 'Row', 'shapeblock' ),
                'id'          => 'layout-row',
                'description' => __( 'Section that holds columns.', 'shapeblock' ),
                'iconClass'    => 'shapeblock-icon-row',
            ],
            [
                'title'       => __( 'Column', 'shapeblock' ),
                'id'          => 'column',
                'description' => __( 'A column inside a Row.', 'shapeblock' ),
                'iconClass'    => 'shapeblock-icon-columns',
            ],
            [
                'title'       => __( 'Simple Gallery', 'shapeblock' ),
                'id'          => 'gallery',
                'description' => __( 'Image gallery with lightbox.', 'shapeblock' ),
                'iconClass'    => 'shapeblock-icon-marquee-logo',
            ],
            [
                'title'       => __( 'Accordion', 'shapeblock' ),
                'id'          => 'faq',
                'description' => __( 'Collapsible FAQ with schema.', 'shapeblock' ),
                'iconClass'    => 'shapeblock-icon-faq-1',
            ],
            [
                'title'       => __( 'Pricing Table', 'shapeblock' ),
                'id'          => 'pricing-table',
                'description' => __( 'Pricing plans with features.', 'shapeblock' ),
                'iconClass'    => 'shapeblock-icon-pricing-table',
            ],
            [
                'title'       => __( 'Button', 'shapeblock' ),
                'id'          => 'button',
                'description' => __( 'Button with icon and styles.', 'shapeblock' ),
                'iconClass'    => 'shapeblock-icon-button',
            ],
            [
                'title'       => __( 'Icon', 'shapeblock' ),
                'id'          => 'icon',
                'description' => __( 'A single icon with a link.', 'shapeblock' ),
                'iconClass'    => 'shapeblock-icon-iconbox',
            ],
            [
                'title'       => __( 'Heading', 'shapeblock' ),
                'id'          => 'heading',
                'description' => __( 'Heading with a sub-heading.', 'shapeblock' ),
                'iconClass'    => 'shapeblock-icon-heading',
            ],
            [
                'title'       => __( 'Paragraph', 'shapeblock' ),
                'id'          => 'paragraph',
                'description' => __( 'Text with its own typography, color and highlights, per device.', 'shapeblock' ),
                'iconClass'    => 'shapeblock-icon-heading',
            ],
            [
                'title'       => __( 'Team Member', 'shapeblock' ),
                'id'          => 'team-grid',
                'description' => __( 'Team members with socials.', 'shapeblock' ),
                'iconClass'    => 'shapeblock-icon-team-grid',
            ],
            [
                'title'       => __( 'Testimonial', 'shapeblock' ),
                'id'          => 'testimonials-grid',
                'description' => __( 'Client reviews with ratings.', 'shapeblock' ),
                'iconClass'    => 'shapeblock-icon-testimonials-grid',
            ],
            [
                'title'       => __( 'Feature List', 'shapeblock' ),
                'id'          => 'feature-list',
                'description' => __( 'Feature list with icons.', 'shapeblock' ),
                'iconClass'    => 'shapeblock-icon-service-list',
            ],
            [
                'title'       => __( 'Google Map', 'shapeblock' ),
                'id'          => 'google-map',
                'description' => __( 'A map of one place or several, with directions.', 'shapeblock' ),
                'iconClass'    => 'shapeblock-icon-map-o',
            ],
            [
                'title'       => __( 'Drop Caps', 'shapeblock' ),
                'id'          => 'drop-caps',
                'description' => __( 'A paragraph that opens with a large first letter.', 'shapeblock' ),
                'iconClass'    => 'shapeblock-icon-heading',
            ],
            [
                'title'       => __( 'Hover Box', 'shapeblock' ),
                'id'          => 'hover-box',
                'description' => __( 'Box that shows text on hover.', 'shapeblock' ),
                'iconClass'    => 'shapeblock-icon-iconbox',
            ],
            [
                'title'       => __( 'Icon Box', 'shapeblock' ),
                'id'          => 'icon-box',
                'description' => __( 'Icon, title and text box.', 'shapeblock' ),
                'iconClass'    => 'shapeblock-icon-iconbox',
            ],
            [
                'title'       => __( 'Icon List', 'shapeblock' ),
                'id'          => 'icon-list',
                'description' => __( 'List of rows with icons.', 'shapeblock' ),
                'iconClass'    => 'shapeblock-icon-service-list',
            ],
            [
                'title'       => __( 'Counter', 'shapeblock' ),
                'id'          => 'counter',
                'description' => __( 'Animated number counter.', 'shapeblock' ),
                'iconClass'    => 'shapeblock-icon-counter',
            ],
            [
                'title'       => __( 'Tabs', 'shapeblock' ),
                'id'          => 'tab',
                'description' => __( 'Content in tabbed panels.', 'shapeblock' ),
                'iconClass'    => 'shapeblock-icon-tab',
            ],
            [
                'title'       => __( 'Countdown', 'shapeblock' ),
                'id'          => 'countdown',
                'description' => __( 'Countdown timer to a date.', 'shapeblock' ),
                'iconClass'    => 'shapeblock-icon-countdown',
            ],
            [
                'title'       => __( 'Contact Info', 'shapeblock' ),
                'id'          => 'contact-info',
                'description' => __( 'Phone, email, address and more, each with an icon and a link.', 'shapeblock' ),
                'iconClass'    => 'shapeblock-icon-iconbox',
            ],
            [
                'title'       => __( 'Call to Action', 'shapeblock' ),
                'id'          => 'call-to-action',
                'description' => __( 'A title, a short line and one or two buttons, with an image, an icon or a background picture.', 'shapeblock' ),
                'iconClass'    => 'shapeblock-icon-button',
            ],
            [
                'title'       => __( 'Alert Box', 'shapeblock' ),
                'id'          => 'alert-box',
                'description' => __( 'A short notice for info, success, a warning or an error, with a close button.', 'shapeblock' ),
                'iconClass'    => 'shapeblock-icon-iconbox',
            ],
            [
                'title'       => __( 'Divider', 'shapeblock' ),
                'id'          => 'divider',
                'description' => __( 'A line between sections, with text or an icon in it.', 'shapeblock' ),
                'iconClass'    => 'shapeblock-icon-row',
            ],
            [
                'title'       => __( 'Business Hours', 'shapeblock' ),
                'id'          => 'business-hours',
                'description' => __( 'Opening hours with today highlighted and an Open now badge.', 'shapeblock' ),
                'iconClass'    => 'shapeblock-icon-countdown',
            ],
            [
                'title'       => __( 'Table', 'shapeblock' ),
                'id'          => 'table',
                'description' => __( 'Data table with icons.', 'shapeblock' ),
                'iconClass'    => 'shapeblock-icon-clients-logo-grid',
            ],
            [
                'title'       => __( 'Social Share', 'shapeblock' ),
                'id'          => 'social-share',
                'description' => __( 'Share buttons for socials.', 'shapeblock' ),
                'iconClass'    => 'shapeblock-icon-social-share',
            ],
            [
                'title'       => __( 'Social Icon', 'shapeblock' ),
                'id'          => 'social-icon',
                'description' => __( 'Linked social media icons.', 'shapeblock' ),
                'iconClass'    => 'shapeblock-icon-social-icons',
            ],
            [
                'title'       => __( 'Progress Bar', 'shapeblock' ),
                'id'          => 'progress',
                'description' => __( 'Progress and skill bars.', 'shapeblock' ),
                'iconClass'    => 'shapeblock-icon-progress-bar',
            ],
            [
                'title'       => __( 'Client Logo', 'shapeblock' ),
                'id'          => 'clients-logo-grid',
                'description' => __( 'A grid of client logos.', 'shapeblock' ),
                'iconClass'    => 'shapeblock-icon-clients-logo-grid',
            ],
            [
                'title'       => __( 'Image Comparison', 'shapeblock' ),
                'id'          => 'image-comparison',
                'description' => __( 'Before / after image slider.', 'shapeblock' ),
                'iconClass'    => 'shapeblock-icon-image-carousel',
            ],
            [
                'title'       => __( 'Scroll to Top', 'shapeblock' ),
                'id'          => 'scroll-to-top',
                'description' => __( 'Button back to page top.', 'shapeblock' ),
                'iconClass'    => 'shapeblock-icon-scroll-top',
            ],
            [
                'title'       => __( 'Offcanvas', 'shapeblock' ),
                'id'          => 'offcanvas',
                'description' => __( 'Button that opens a panel.', 'shapeblock' ),
                'iconClass'    => 'shapeblock-icon-canvas',
            ],
            [
                'title'       => __( 'Search', 'shapeblock' ),
                'id'          => 'search',
                'description' => __( 'Search popup or search field.', 'shapeblock' ),
                'iconClass'    => 'shapeblock-icon-search',
            ],
            [
                'title'       => __( 'Breadcrumb', 'shapeblock' ),
                'id'          => 'breadcrumb',
                'description' => __( 'Breadcrumb trail for pages.', 'shapeblock' ),
                'iconClass'    => 'shapeblock-icon-tab',
            ],
            [
                'title'       => __( 'Menu', 'shapeblock' ),
                'id'          => 'menu',
                'description' => __( 'Navigation menu with styles.', 'shapeblock' ),
                'iconClass'    => 'shapeblock-icon-navigation',
            ],
            [
                'title'       => __( 'Slider', 'shapeblock' ),
                'id'          => 'slider',
                'description' => __( 'Full-width image slider.', 'shapeblock' ),
                'iconClass'    => 'shapeblock-icon-slider',
            ],
            [
                'title'       => __( 'Image Carousel', 'shapeblock' ),
                'id'          => 'image-carousel',
                'description' => __( 'Images in a carousel.', 'shapeblock' ),
                'iconClass'    => 'shapeblock-icon-image-horizontal-scroll',
            ],
            [
                'title'       => __( 'Isotope Filter', 'shapeblock' ),
                'id'          => 'isotope',
                'description' => __( 'Filterable grid by category.', 'shapeblock' ),
                'iconClass'    => 'shapeblock-icon-filterable-gallery',
            ],
            [
                'title'       => __( 'Filterable List', 'shapeblock' ),
                'id'          => 'filter-list',
                'description' => __( 'Links with icons, filter buttons and search.', 'shapeblock' ),
                'iconClass'    => 'shapeblock-icon-service-list',
            ],
            [
                'title'       => __( 'Sticky Stack', 'shapeblock' ),
                'id'          => 'sticky-stack',
                'description' => __( 'Cards that stack on scroll.', 'shapeblock' ),
                'iconClass'    => 'shapeblock-icon-process-slider',
            ],
        ];

        // The tab each block is listed under on the dashboard.
        $categories = array(
            'layout-row'        => 'layout',
            'column'            => 'layout',
            'sticky-stack'      => 'layout',
            'heading'           => 'content',
            'paragraph'         => 'content',
            'button'            => 'content',
            'icon'              => 'content',
            'icon-box'          => 'content',
            'icon-list'         => 'content',
            'feature-list'      => 'content',
            'drop-caps'         => 'content',
            'faq'               => 'content',
            'tab'               => 'content',
            'table'             => 'content',
            'hover-box'         => 'content',
            'slider'            => 'media',
            'image-carousel'    => 'media',
            'gallery'           => 'media',
            'image-comparison'  => 'media',
            'clients-logo-grid' => 'media',
            'google-map'        => 'media',
            'team-grid'         => 'showcase',
            'testimonials-grid' => 'showcase',
            'pricing-table'     => 'showcase',
            'counter'           => 'showcase',
            'progress'          => 'showcase',
            'isotope'           => 'showcase',
            'filter-list'       => 'content',
            'countdown'         => 'showcase',
            'business-hours'    => 'content',
            'divider'           => 'content',
            'contact-info'      => 'content',
            'call-to-action'    => 'content',
            'alert-box'         => 'content',
            'menu'              => 'header-footer',
            'search'            => 'header-footer',
            'breadcrumb'        => 'header-footer',
            'offcanvas'         => 'header-footer',
            'scroll-to-top'     => 'header-footer',
            'social-icon'       => 'header-footer',
            'post-grid'         => 'posts',
            'post-list'         => 'posts',
            'social-share'      => 'posts',
        );

        // Merge status from DB; a block never switched either way takes the
        // install's default. Every block in this plugin is free; the dashboard
        // shows that as a tag.
        $starter = 'starter' === $this->defaults_mode( wp_list_pluck( $blocks, 'id' ) );
        foreach ($blocks as &$block) {
            $default            = ( ! $starter || in_array( $block['id'], self::STARTER, true ) ) ? 'enable' : 'disable';
            $block['category']  = isset( $categories[ $block['id'] ] ) ? $categories[ $block['id'] ] : '';
            $block['status']    = 'disable' === get_option( 'shapeblock_block_' . $block['id'], $default ) ? 'disable' : 'enable';
            $block['badge']     = __( 'Free', 'shapeblock' );
            $block['badgeType'] = 'free';
        }
        unset($block);

        $blocks = apply_filters('shapeblock_blocks', $blocks);

        return $blocks;
    }

    /**
     * 'starter' or 'all' (see DEFAULTS_OPTION), worked out once and stored.
     *
     * A site counts as already using ShapeBlock when it has any of its
     * settings saved or any content with one of its blocks in it.
     *
     * @param string[] $ids Block ids.
     * @return string
     */
    private function defaults_mode( $ids ) {
        $mode = get_option( self::DEFAULTS_OPTION );
        if ( 'starter' === $mode || 'all' === $mode ) {
            return $mode;
        }

        $used = false !== get_option( 'shapeblock_colors' ) || false !== get_option( 'shapeblock_layout' );
        foreach ( $ids as $id ) {
            if ( $used ) {
                break;
            }
            $used = false !== get_option( 'shapeblock_block_' . $id );
        }
        if ( ! $used ) {
            $found = get_posts(
                array(
                    'post_type'        => array( 'post', 'page', 'wp_block', 'wp_template', 'wp_template_part', 'wp_navigation', 'shapeblock-template', 'shapeblock-builder' ),
                    'post_status'      => array( 'publish', 'draft', 'pending', 'private', 'future' ),
                    's'                => 'wp:shapeblock/',
                    'numberposts'      => 1,
                    'fields'           => 'ids',
                    'no_found_rows'    => true,
                )
            );
            $used = ! empty( $found );
        }

        $mode = $used ? 'all' : 'starter';
        update_option( self::DEFAULTS_OPTION, $mode, false );
        return $mode;
    }

    /**
     * The kinds of block, in order: slug => label. The Blocks page groups its
     * list by them, one tab each.
     *
     * @return array<string,string>
     */
    public function get_categories() {
        $categories = array(
            'layout'        => __( 'Layout', 'shapeblock' ),
            'content'       => __( 'Content', 'shapeblock' ),
            'media'         => __( 'Media', 'shapeblock' ),
            'header-footer' => __( 'Header Footer', 'shapeblock' ),
            'showcase'      => __( 'Showcase', 'shapeblock' ),
            'posts'         => __( 'Posts & Site', 'shapeblock' ),
            'form'          => __( 'Form', 'shapeblock' ),
            'feed'          => __( 'Feed', 'shapeblock' ),
        );

        /**
         * Filter the kinds of block on the Blocks page.
         *
         * @param array<string,string> $categories Slug => label.
         */
        return (array) apply_filters( 'shapeblock_block_categories', $categories );
    }
}