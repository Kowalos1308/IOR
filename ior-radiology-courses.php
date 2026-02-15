<?php
/**
 * Plugin Name: IOR Radiology Courses for WooCommerce
 * Description: Sprzedaż kursów i modułów wideo dla inspektorów ochrony radiologicznej z integracją WooCommerce, subskrypcjami czasowymi i SEO.
 * Version: 1.0.0
 * Author: IOR
 * Requires at least: 6.3
 * Requires PHP: 8.0
 * Text Domain: ior-radiology-courses
 */

if (! defined('ABSPATH')) {
    exit;
}

final class IOR_Radiology_Courses
{
    private const USER_ACCESS_META = '_ior_course_access';

    public function __construct()
    {
        add_action('init', [$this, 'register_post_types']);
        add_action('init', [$this, 'register_taxonomy']);
        add_action('init', [$this, 'register_custom_rewrite']);
        add_filter('query_vars', [$this, 'register_query_vars']);
        add_action('parse_request', [$this, 'resolve_course_or_module_route']);
        add_filter('post_type_link', [$this, 'override_course_module_permalink'], 10, 2);
        add_action('add_meta_boxes', [$this, 'register_content_meta_boxes']);
        add_action('save_post_ior_course', [$this, 'save_content_meta']);
        add_action('save_post_ior_module', [$this, 'save_content_meta']);
        add_action('save_post_ior_video', [$this, 'save_video_meta']);

        add_action('wp_enqueue_scripts', [$this, 'enqueue_assets']);
        add_action('admin_enqueue_scripts', [$this, 'enqueue_admin_assets']);

        add_shortcode('ior_courses_grid', [$this, 'render_courses_grid_shortcode']);
        add_shortcode('ior_user_subscriptions', [$this, 'render_user_subscriptions_shortcode']);

        add_action('template_redirect', [$this, 'protect_video_content']);
        add_filter('the_content', [$this, 'inject_video_player'], 20);
        add_filter('the_content', [$this, 'inject_course_outline'], 21);

        add_action('admin_menu', [$this, 'register_admin_subscriptions_page']);
        add_action('woocommerce_product_options_general_product_data', [$this, 'render_wc_product_fields']);
        add_action('woocommerce_process_product_meta', [$this, 'save_wc_product_fields']);
        add_action('woocommerce_order_status_completed', [$this, 'grant_order_access']);
        add_action('woocommerce_order_status_processing', [$this, 'grant_order_access']);

        add_action('init', [$this, 'register_account_endpoint']);
        add_filter('woocommerce_account_menu_items', [$this, 'add_account_menu_item']);
        add_action('woocommerce_account_kursy-subskrypcje_endpoint', [$this, 'render_account_endpoint']);

        add_action('add_meta_boxes', [$this, 'register_seo_meta_box']);
        add_action('save_post', [$this, 'save_seo_meta']);
        add_action('wp_head', [$this, 'render_seo_meta'], 2);

        add_action('init', [$this, 'register_dynamic_block']);
    }

    public static function activate(): void
    {
        $plugin = new self();
        $plugin->register_post_types();
        $plugin->register_taxonomy();
        $plugin->register_custom_rewrite();
        $plugin->register_account_endpoint();
        flush_rewrite_rules();
    }

    public static function deactivate(): void
    {
        flush_rewrite_rules();
    }

    public function register_post_types(): void
    {
        register_post_type('ior_course', [
            'label'               => 'Kursy',
            'public'              => true,
            'has_archive'         => 'kurs',
            'show_in_rest'        => true,
            'menu_icon'           => 'dashicons-welcome-learn-more',
            'supports'            => ['title', 'editor', 'thumbnail', 'excerpt', 'revisions', 'author'],
            'rewrite'             => false,
            'publicly_queryable'  => true,
        ]);

        register_post_type('ior_module', [
            'label'               => 'Moduły',
            'public'              => true,
            'has_archive'         => false,
            'show_in_rest'        => true,
            'menu_icon'           => 'dashicons-screenoptions',
            'supports'            => ['title', 'editor', 'thumbnail', 'excerpt', 'revisions'],
            'rewrite'             => false,
            'publicly_queryable'  => true,
        ]);

        register_post_type('ior_video', [
            'label'               => 'Filmy',
            'public'              => true,
            'has_archive'         => false,
            'show_in_rest'        => true,
            'menu_icon'           => 'dashicons-video-alt3',
            'supports'            => ['title', 'editor', 'thumbnail', 'excerpt', 'revisions'],
            'rewrite'             => ['slug' => 'film-kursu', 'with_front' => false],
            'publicly_queryable'  => true,
        ]);
    }

    public function register_taxonomy(): void
    {
        register_taxonomy('ior_course_category', ['ior_course', 'ior_module'], [
            'label'         => 'Kategorie kursów',
            'public'        => true,
            'hierarchical'  => true,
            'show_in_rest'  => true,
            'rewrite'       => ['slug' => 'kurs-kategoria'],
        ]);
    }

    public function register_custom_rewrite(): void
    {
        add_rewrite_rule('^kurs/([^/]+)/?$', 'index.php?ior_course_or_module=$matches[1]', 'top');
    }

    public function register_query_vars(array $vars): array
    {
        $vars[] = 'ior_course_or_module';
        return $vars;
    }

    public function resolve_course_or_module_route(\WP $wp): void
    {
        if (empty($wp->query_vars['ior_course_or_module'])) {
            return;
        }

        $slug = sanitize_title($wp->query_vars['ior_course_or_module']);
        $post = get_page_by_path($slug, OBJECT, ['ior_course', 'ior_module']);

        if (! $post instanceof \WP_Post) {
            $wp->query_vars['error'] = '404';
            return;
        }

        $wp->query_vars['post_type'] = $post->post_type;
        $wp->query_vars['name'] = $post->post_name;
        unset($wp->query_vars['ior_course_or_module']);
    }

    public function override_course_module_permalink(string $permalink, \WP_Post $post): string
    {
        if (in_array($post->post_type, ['ior_course', 'ior_module'], true)) {
            return home_url('/kurs/' . $post->post_name . '/');
        }

        return $permalink;
    }

    public function register_content_meta_boxes(): void
    {
        add_meta_box('ior_module_settings', 'Ustawienia modułu', [$this, 'render_module_meta_box'], 'ior_module', 'side');
        add_meta_box('ior_video_settings', 'Ustawienia filmu', [$this, 'render_video_meta_box'], 'ior_video', 'normal');
    }

    public function render_module_meta_box(\WP_Post $post): void
    {
        wp_nonce_field('ior_module_settings', 'ior_module_nonce');
        $course_id = (int) get_post_meta($post->ID, '_ior_parent_course_id', true);
        $courses = get_posts([
            'post_type' => 'ior_course',
            'post_status' => 'publish',
            'numberposts' => -1,
        ]);

        echo '<p><label for="ior_parent_course_id"><strong>Powiązany kurs</strong></label></p>';
        echo '<select name="ior_parent_course_id" id="ior_parent_course_id" style="width:100%;">';
        echo '<option value="0">— Brak —</option>';

        foreach ($courses as $course) {
            printf(
                '<option value="%d" %s>%s</option>',
                (int) $course->ID,
                selected($course_id, (int) $course->ID, false),
                esc_html($course->post_title)
            );
        }

        echo '</select>';
    }

    public function render_video_meta_box(\WP_Post $post): void
    {
        wp_nonce_field('ior_video_settings', 'ior_video_nonce');
        $module_id = (int) get_post_meta($post->ID, '_ior_parent_module_id', true);
        $video_url = (string) get_post_meta($post->ID, '_ior_video_url', true);
        $watermark = (string) get_post_meta($post->ID, '_ior_video_warning', true);
        $modules = get_posts([
            'post_type' => 'ior_module',
            'post_status' => 'publish',
            'numberposts' => -1,
        ]);

        echo '<p><label for="ior_parent_module_id"><strong>Powiązany moduł</strong></label></p>';
        echo '<select name="ior_parent_module_id" id="ior_parent_module_id" style="width:100%;">';
        echo '<option value="0">— Wybierz moduł —</option>';

        foreach ($modules as $module) {
            printf(
                '<option value="%d" %s>%s</option>',
                (int) $module->ID,
                selected($module_id, (int) $module->ID, false),
                esc_html($module->post_title)
            );
        }

        echo '</select>';
        echo '<p><label for="ior_video_url"><strong>URL filmu (MP4 / HLS)</strong></label></p>';
        printf('<input type="url" name="ior_video_url" id="ior_video_url" value="%s" style="width:100%;" />', esc_attr($video_url));
        echo '<p><label for="ior_video_warning"><strong>Komunikat o zakazie rozpowszechniania</strong></label></p>';
        printf('<textarea name="ior_video_warning" id="ior_video_warning" style="width:100%%;min-height:90px;">%s</textarea>', esc_textarea($watermark ?: 'Materiał szkoleniowy IOR – kopiowanie, nagrywanie ekranu i rozpowszechnianie zabronione.'));
    }

    public function save_content_meta(int $post_id): void
    {
        if (! isset($_POST['ior_module_nonce']) || ! wp_verify_nonce(sanitize_text_field(wp_unslash($_POST['ior_module_nonce'])), 'ior_module_settings')) {
            return;
        }

        if (defined('DOING_AUTOSAVE') && DOING_AUTOSAVE) {
            return;
        }

        if (! current_user_can('edit_post', $post_id)) {
            return;
        }

        $course_id = isset($_POST['ior_parent_course_id']) ? (int) $_POST['ior_parent_course_id'] : 0;
        update_post_meta($post_id, '_ior_parent_course_id', $course_id);
    }

    public function save_video_meta(int $post_id): void
    {
        if (! isset($_POST['ior_video_nonce']) || ! wp_verify_nonce(sanitize_text_field(wp_unslash($_POST['ior_video_nonce'])), 'ior_video_settings')) {
            return;
        }

        if (defined('DOING_AUTOSAVE') && DOING_AUTOSAVE) {
            return;
        }

        if (! current_user_can('edit_post', $post_id)) {
            return;
        }

        $module_id = isset($_POST['ior_parent_module_id']) ? (int) $_POST['ior_parent_module_id'] : 0;
        $video_url = isset($_POST['ior_video_url']) ? esc_url_raw(wp_unslash($_POST['ior_video_url'])) : '';
        $warning = isset($_POST['ior_video_warning']) ? sanitize_textarea_field(wp_unslash($_POST['ior_video_warning'])) : '';

        update_post_meta($post_id, '_ior_parent_module_id', $module_id);
        update_post_meta($post_id, '_ior_video_url', $video_url);
        update_post_meta($post_id, '_ior_video_warning', $warning);
    }

    public function enqueue_assets(): void
    {
        wp_enqueue_style('ior-radiology-courses', plugins_url('assets/style.css', __FILE__), [], '1.0.0');
        wp_enqueue_script('ior-radiology-courses', plugins_url('assets/script.js', __FILE__), [], '1.0.0', true);
    }

    public function enqueue_admin_assets(): void
    {
        wp_enqueue_style('ior-radiology-courses-admin', plugins_url('assets/admin.css', __FILE__), [], '1.0.0');
    }

    public function render_courses_grid_shortcode(): string
    {
        $courses = get_posts([
            'post_type' => 'ior_course',
            'post_status' => 'publish',
            'numberposts' => 12,
        ]);

        if (! $courses) {
            return '<p>Brak opublikowanych kursów.</p>';
        }

        ob_start();
        echo '<div class="ior-course-grid">';
        foreach ($courses as $course) {
            $image = get_the_post_thumbnail_url($course->ID, 'large');
            echo '<article class="ior-card">';
            if ($image) {
                printf('<a href="%s"><img src="%s" alt="%s" loading="lazy" /></a>', esc_url(get_permalink($course->ID)), esc_url($image), esc_attr($course->post_title));
            }
            printf('<h3><a href="%s">%s</a></h3>', esc_url(get_permalink($course->ID)), esc_html($course->post_title));
            printf('<p>%s</p>', esc_html(wp_trim_words($course->post_excerpt ?: wp_strip_all_tags($course->post_content), 20)));
            echo '</article>';
        }
        echo '</div>';
        return (string) ob_get_clean();
    }

    public function render_user_subscriptions_shortcode(): string
    {
        if (! is_user_logged_in()) {
            return '<p>Zaloguj się, aby zobaczyć aktywne subskrypcje.</p>';
        }

        return $this->get_user_subscriptions_markup(get_current_user_id());
    }

    private function get_user_subscriptions_markup(int $user_id): string
    {
        $access = get_user_meta($user_id, self::USER_ACCESS_META, true);
        if (! is_array($access) || empty($access)) {
            return '<p>Brak aktywnych dostępów.</p>';
        }

        ob_start();
        echo '<table class="ior-subscriptions-table"><thead><tr><th>Pozycja</th><th>Ważne do</th><th>Pozostało</th></tr></thead><tbody>';
        foreach ($access as $content_id => $entry) {
            $expires = isset($entry['expires']) ? (int) $entry['expires'] : 0;
            if ($expires < time()) {
                continue;
            }
            $post = get_post((int) $content_id);
            if (! $post) {
                continue;
            }
            $left_days = (int) ceil(($expires - time()) / DAY_IN_SECONDS);
            printf(
                '<tr><td><a href="%s">%s</a></td><td>%s</td><td>%d dni</td></tr>',
                esc_url(get_permalink($post)),
                esc_html($post->post_title),
                esc_html(wp_date('Y-m-d', $expires)),
                $left_days
            );
        }
        echo '</tbody></table>';
        return (string) ob_get_clean();
    }

    public function protect_video_content(): void
    {
        if (! is_singular('ior_video')) {
            return;
        }

        if (! is_user_logged_in()) {
            auth_redirect();
        }

        $video_id = get_queried_object_id();
        $module_id = (int) get_post_meta($video_id, '_ior_parent_module_id', true);
        $course_id = (int) get_post_meta($module_id, '_ior_parent_course_id', true);

        if (! $this->user_has_access(get_current_user_id(), $module_id) && ! $this->user_has_access(get_current_user_id(), $course_id)) {
            wp_die('Brak aktywnego dostępu do tego materiału. Kup moduł lub pełny kurs.', 'Dostęp wymagany', ['response' => 403]);
        }
    }

    public function inject_video_player(string $content): string
    {
        if (! is_singular('ior_video') || ! in_the_loop() || ! is_main_query()) {
            return $content;
        }

        $video_id = get_queried_object_id();
        $video_url = (string) get_post_meta($video_id, '_ior_video_url', true);
        if (! $video_url) {
            return $content;
        }

        $warning = (string) get_post_meta($video_id, '_ior_video_warning', true);
        $user = wp_get_current_user();
        $watermark = sprintf('%s | %s | %s', $warning, $user->user_email ?: 'gość', wp_date('Y-m-d H:i'));

        ob_start();
        echo '<div class="ior-protected-video" data-warning="' . esc_attr($warning) . '">';
        echo '<p class="ior-legal-warning">' . esc_html($warning) . '</p>';
        echo '<div class="ior-watermark">' . esc_html($watermark) . '</div>';
        echo '<video controls controlsList="nodownload noplaybackrate" disablePictureInPicture playsinline oncontextmenu="return false;">';
        echo '<source src="' . esc_url($video_url) . '" type="video/mp4" />';
        echo 'Twoja przeglądarka nie obsługuje HTML5 video.';
        echo '</video></div>';

        return $content . (string) ob_get_clean();
    }

    public function inject_course_outline(string $content): string
    {
        if (! is_singular(['ior_course', 'ior_module']) || ! in_the_loop() || ! is_main_query()) {
            return $content;
        }

        $post_id = get_the_ID();

        if (get_post_type($post_id) === 'ior_course') {
            $modules = get_posts([
                'post_type' => 'ior_module',
                'post_status' => 'publish',
                'numberposts' => -1,
                'meta_key' => '_ior_parent_course_id',
                'meta_value' => $post_id,
            ]);

            if (! $modules) {
                return $content;
            }

            $extra = '<section class="ior-outline"><h2>Moduły kursu</h2><ul>';
            foreach ($modules as $module) {
                $extra .= sprintf('<li><a href="%s">%s</a></li>', esc_url(get_permalink($module)), esc_html($module->post_title));
            }
            $extra .= '</ul></section>';

            return $content . $extra;
        }

        $videos = get_posts([
            'post_type' => 'ior_video',
            'post_status' => 'publish',
            'numberposts' => -1,
            'meta_key' => '_ior_parent_module_id',
            'meta_value' => $post_id,
        ]);

        if (! $videos) {
            return $content;
        }

        $extra = '<section class="ior-outline"><h2>Filmy w module</h2><ul>';
        foreach ($videos as $video) {
            $extra .= sprintf('<li><a href="%s">%s</a></li>', esc_url(get_permalink($video)), esc_html($video->post_title));
        }
        $extra .= '</ul></section>';

        return $content . $extra;
    }

    public function register_admin_subscriptions_page(): void
    {
        add_submenu_page(
            'edit.php?post_type=ior_course',
            'Subskrypcje kursów',
            'Subskrypcje',
            'manage_options',
            'ior-subscriptions',
            [$this, 'render_admin_subscriptions_page']
        );
    }

    public function render_admin_subscriptions_page(): void
    {
        if (! current_user_can('manage_options')) {
            return;
        }

        $users = get_users(['fields' => ['ID', 'user_email', 'display_name']]);
        echo '<div class="wrap"><h1>Zakupione subskrypcje</h1><table class="widefat striped"><thead><tr><th>Użytkownik</th><th>E-mail</th><th>Dostępy</th></tr></thead><tbody>';

        foreach ($users as $user) {
            $access = get_user_meta($user->ID, self::USER_ACCESS_META, true);
            $items = [];
            if (is_array($access)) {
                foreach ($access as $content_id => $entry) {
                    $expires = isset($entry['expires']) ? (int) $entry['expires'] : 0;
                    if ($expires < time()) {
                        continue;
                    }
                    $content = get_post((int) $content_id);
                    if ($content) {
                        $items[] = sprintf('%s (do %s)', $content->post_title, wp_date('Y-m-d', $expires));
                    }
                }
            }

            printf(
                '<tr><td>%s</td><td>%s</td><td>%s</td></tr>',
                esc_html($user->display_name),
                esc_html($user->user_email),
                esc_html($items ? implode(' | ', $items) : 'Brak aktywnych')
            );
        }

        echo '</tbody></table></div>';
    }

    public function render_wc_product_fields(): void
    {
        if (! function_exists('woocommerce_wp_select')) {
            return;
        }

        global $post;

        echo '<div class="options_group">';

        woocommerce_wp_select([
            'id'          => '_ior_access_type',
            'label'       => 'Dostęp IOR',
            'options'     => [
                '' => 'Brak',
                'course' => 'Pełny kurs',
                'module' => 'Pojedynczy moduł',
            ],
            'description' => 'Powiąż produkt z dostępem do kursu lub modułu.',
            'desc_tip'    => true,
        ]);

        $options = ['' => '— Wybierz element —'];
        $items = get_posts([
            'post_type' => ['ior_course', 'ior_module'],
            'post_status' => 'publish',
            'numberposts' => -1,
        ]);

        foreach ($items as $item) {
            $options[(string) $item->ID] = sprintf('[%s] %s', $item->post_type === 'ior_course' ? 'kurs' : 'moduł', $item->post_title);
        }

        woocommerce_wp_select([
            'id'          => '_ior_access_target_id',
            'label'       => 'Element kursu',
            'options'     => $options,
            'description' => 'Kurs lub moduł odblokowywany po zakupie.',
            'desc_tip'    => true,
        ]);

        woocommerce_wp_text_input([
            'id' => '_ior_access_duration_value',
            'label' => 'Okres dostępu',
            'type' => 'number',
            'custom_attributes' => ['min' => 1, 'step' => 1],
            'description' => 'Np. 1 miesiąc, 12 miesięcy.',
            'desc_tip' => true,
        ]);

        woocommerce_wp_select([
            'id'          => '_ior_access_duration_unit',
            'label'       => 'Jednostka',
            'options'     => ['month' => 'Miesiąc(e)', 'year' => 'Rok/lata'],
            'description' => 'Wybierz jednostkę okresu dostępu.',
            'desc_tip'    => true,
        ]);

        echo '</div>';
    }

    public function save_wc_product_fields(int $product_id): void
    {
        $keys = [
            '_ior_access_type' => 'sanitize_key',
            '_ior_access_target_id' => 'absint',
            '_ior_access_duration_value' => 'absint',
            '_ior_access_duration_unit' => 'sanitize_key',
        ];

        foreach ($keys as $key => $callback) {
            $raw = isset($_POST[$key]) ? wp_unslash($_POST[$key]) : '';
            $value = is_callable($callback) ? call_user_func($callback, $raw) : sanitize_text_field($raw);
            update_post_meta($product_id, $key, $value);
        }
    }

    public function grant_order_access(int $order_id): void
    {
        $order = wc_get_order($order_id);
        if (! $order instanceof \WC_Order) {
            return;
        }

        $user_id = (int) $order->get_user_id();
        if ($user_id <= 0) {
            return;
        }

        $access = get_user_meta($user_id, self::USER_ACCESS_META, true);
        if (! is_array($access)) {
            $access = [];
        }

        foreach ($order->get_items() as $item) {
            $product_id = (int) $item->get_product_id();
            $target_id = (int) get_post_meta($product_id, '_ior_access_target_id', true);
            $duration_value = max(1, (int) get_post_meta($product_id, '_ior_access_duration_value', true));
            $duration_unit = (string) get_post_meta($product_id, '_ior_access_duration_unit', true);

            if ($target_id <= 0) {
                continue;
            }

            $expires = $duration_unit === 'year'
                ? strtotime('+' . $duration_value . ' year')
                : strtotime('+' . $duration_value . ' month');

            $current_expiry = isset($access[$target_id]['expires']) ? (int) $access[$target_id]['expires'] : 0;
            $access[$target_id] = [
                'expires' => max($expires ?: 0, $current_expiry),
                'product_id' => $product_id,
                'order_id' => $order_id,
            ];
        }

        update_user_meta($user_id, self::USER_ACCESS_META, $access);
    }

    private function user_has_access(int $user_id, int $content_id): bool
    {
        if ($content_id <= 0) {
            return false;
        }

        $access = get_user_meta($user_id, self::USER_ACCESS_META, true);
        if (! is_array($access) || ! isset($access[$content_id])) {
            return false;
        }

        $expires = isset($access[$content_id]['expires']) ? (int) $access[$content_id]['expires'] : 0;
        return $expires > time();
    }

    public function register_account_endpoint(): void
    {
        add_rewrite_endpoint('kursy-subskrypcje', EP_ROOT | EP_PAGES);
    }

    public function add_account_menu_item(array $items): array
    {
        $logout = $items['customer-logout'] ?? null;
        unset($items['customer-logout']);
        $items['kursy-subskrypcje'] = 'Subskrypcje kursów';
        if ($logout) {
            $items['customer-logout'] = $logout;
        }
        return $items;
    }

    public function render_account_endpoint(): void
    {
        echo wp_kses_post($this->get_user_subscriptions_markup(get_current_user_id()));
    }

    public function register_seo_meta_box(): void
    {
        foreach (['ior_course', 'ior_module', 'ior_video'] as $post_type) {
            add_meta_box('ior_seo_settings', 'SEO kursu', [$this, 'render_seo_meta_box'], $post_type, 'normal', 'high');
        }
    }

    public function render_seo_meta_box(\WP_Post $post): void
    {
        wp_nonce_field('ior_seo_settings', 'ior_seo_nonce');
        $title = (string) get_post_meta($post->ID, '_ior_seo_title', true);
        $description = (string) get_post_meta($post->ID, '_ior_seo_description', true);
        $noindex = (string) get_post_meta($post->ID, '_ior_seo_noindex', true);

        echo '<p><label for="ior_seo_title"><strong>SEO Title</strong></label></p>';
        printf('<input type="text" name="ior_seo_title" id="ior_seo_title" value="%s" style="width:100%;" maxlength="70" />', esc_attr($title));

        echo '<p><label for="ior_seo_description"><strong>Meta description</strong></label></p>';
        printf('<textarea name="ior_seo_description" id="ior_seo_description" style="width:100%%;min-height:90px;" maxlength="160">%s</textarea>', esc_textarea($description));

        echo '<p>';
        printf('<label><input type="checkbox" name="ior_seo_noindex" value="1" %s /> Ustaw noindex</label>', checked($noindex, '1', false));
        echo '</p>';
    }

    public function save_seo_meta(int $post_id): void
    {
        if (! isset($_POST['ior_seo_nonce']) || ! wp_verify_nonce(sanitize_text_field(wp_unslash($_POST['ior_seo_nonce'])), 'ior_seo_settings')) {
            return;
        }

        if (defined('DOING_AUTOSAVE') && DOING_AUTOSAVE) {
            return;
        }

        if (! current_user_can('edit_post', $post_id)) {
            return;
        }

        $title = isset($_POST['ior_seo_title']) ? sanitize_text_field(wp_unslash($_POST['ior_seo_title'])) : '';
        $description = isset($_POST['ior_seo_description']) ? sanitize_textarea_field(wp_unslash($_POST['ior_seo_description'])) : '';
        $noindex = isset($_POST['ior_seo_noindex']) ? '1' : '0';

        update_post_meta($post_id, '_ior_seo_title', $title);
        update_post_meta($post_id, '_ior_seo_description', $description);
        update_post_meta($post_id, '_ior_seo_noindex', $noindex);
    }

    public function render_seo_meta(): void
    {
        if (! is_singular(['ior_course', 'ior_module', 'ior_video'])) {
            return;
        }

        $post_id = get_queried_object_id();
        $title = (string) get_post_meta($post_id, '_ior_seo_title', true);
        $description = (string) get_post_meta($post_id, '_ior_seo_description', true);
        $noindex = (string) get_post_meta($post_id, '_ior_seo_noindex', true);

        if ($title) {
            echo '<meta property="og:title" content="' . esc_attr($title) . '" />' . PHP_EOL;
        }

        if ($description) {
            echo '<meta name="description" content="' . esc_attr($description) . '" />' . PHP_EOL;
            echo '<meta property="og:description" content="' . esc_attr($description) . '" />' . PHP_EOL;
        }

        if ($noindex === '1') {
            echo '<meta name="robots" content="noindex,follow" />' . PHP_EOL;
        }

        $schema = [
            '@context' => 'https://schema.org',
            '@type' => get_post_type($post_id) === 'ior_video' ? 'VideoObject' : 'Course',
            'name' => get_the_title($post_id),
            'description' => wp_strip_all_tags($description ?: get_the_excerpt($post_id)),
            'url' => get_permalink($post_id),
        ];

        echo '<script type="application/ld+json">' . wp_json_encode($schema, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) . '</script>' . PHP_EOL;
    }

    public function register_dynamic_block(): void
    {
        if (! function_exists('register_block_type')) {
            return;
        }

        register_block_type('ior/courses-grid', [
            'render_callback' => function (): string {
                return $this->render_courses_grid_shortcode();
            },
            'attributes' => [],
        ]);
    }
}

register_activation_hook(__FILE__, ['IOR_Radiology_Courses', 'activate']);
register_deactivation_hook(__FILE__, ['IOR_Radiology_Courses', 'deactivate']);
new IOR_Radiology_Courses();
