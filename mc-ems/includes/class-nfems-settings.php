<?php
if (!defined('ABSPATH')) exit;

class NFEMS_Settings {

    const OPTION_KEY = 'nfems_settings';

    public static function defaults(): array {
        return [
            'tutor_gate_enabled' => 1,
            'tutor_gate_unlock_lead_minutes' => 0,
            'tutor_gate_booking_expiry_value' => 0,
            'tutor_gate_booking_expiry_unit'  => 'hours',
            'tutor_gate_course_ids' => [],
'anticipo_ore_prenotazione' => 48,  // booking allowed up to X hours before
            'consenti_annullamento'     => 1,
            'annullamento_ore'          => 48,  // annullamento consentito fino a X ore prima
            'cap_view_bookings'         => 'nfems_view_bookings',
            'cap_assign_proctor'        => 'nfems_assign_proctor',
            'cap_admin'                 => 'manage_options',

            // Pages
            'booking_page_id'           => 0,
            'manage_booking_page_id'    => 0,
        ];
    }

    /**
     * Selected booking page ID (0 if not set).
     */
    public static function get_booking_page_id(): int {
        return max(0, self::get_int('booking_page_id'));
    }

    /**
     * Booking page URL (empty string if not set / invalid).
     */
    public static function get_booking_page_url(): string {
        $pid = self::get_booking_page_id();
        if ($pid <= 0) return '';
        $p = get_post($pid);
        if (!$p || $p->post_type !== 'page' || $p->post_status !== 'publish') return '';
        return (string) get_permalink($pid);
    }

    /**
     * Selected manage-booking page ID (0 if not set).
     */
    public static function get_manage_booking_page_id(): int {
        return max(0, self::get_int('manage_booking_page_id'));
    }

    /**
     * Manage-booking page URL (empty string if not set / invalid).
     */
    public static function get_manage_booking_page_url(): string {
        $pid = self::get_manage_booking_page_id();
        if ($pid <= 0) return '';
        $p = get_post($pid);
        if (!$p || $p->post_type !== 'page' || $p->post_status !== 'publish') return '';
        return (string) get_permalink($pid);
    }


    public static function get(): array {
        $opt = get_option(self::OPTION_KEY, []);
        if (!is_array($opt)) $opt = [];
        return array_merge(self::defaults(), $opt);
    }

    public static function get_int(string $key): int {
        $o = self::get();
        return (int) ($o[$key] ?? 0);
    }


    public static function get_array(string $key): array {
        $o = self::get();
        $v = $o[$key] ?? [];
        return is_array($v) ? $v : [];
    }

    public static function get_gate_course_ids(): array {
        $ids = self::get_array('tutor_gate_course_ids');
        $clean = [];
        foreach ($ids as $id) {
            $id = absint($id);
            if ($id > 0) $clean[] = $id;
        }
        return array_values(array_unique($clean));
    }

    public static function get_str(string $key): string {
        $o = self::get();
        return (string) ($o[$key] ?? '');
    }

    public static function init_admin(): void {
        add_action('admin_menu', [__CLASS__, 'menu']);
        add_action('admin_init', [__CLASS__, 'register']);
    }

    public static function menu(): void {
        // 1) In __('Settings', 'mc-ems')
        add_options_page(
            'MC-EMS',
            'MC-EMS',
            'manage_options',
            'nfems-settings',
            [__CLASS__, 'render']
        );

        // 2) Anche sotto il CPT __('Exam sessions', 'mc-ems')
        add_submenu_page(
            'edit.php?post_type=' . NFEMS_CPT_Sessioni_Esame::CPT,
            __('MC-EMS Settings', 'mc-ems'),
            __('MC-EMS Settings', 'mc-ems'),
            'manage_options',
            'nfems-settings-cpt',
            [__CLASS__, 'render']
        );
    }

    public static function register(): void {
        
        add_action('wp_ajax_mcems_search_pages', [__CLASS__, 'ajax_search_pages']);
register_setting(self::OPTION_KEY, self::OPTION_KEY, [__CLASS__, 'sanitize']);

        add_settings_section('nfems_section_main', __('Bookings', 'mc-ems'), function () {
            echo '<p class="description">Main rules for booking availability and cancellations.</p>';
        }, self::OPTION_KEY);

        add_settings_field('anticipo_ore_prenotazione', __('Booking allowed up to (hours)', 'mc-ems'), [__CLASS__, 'field_number'], self::OPTION_KEY, 'nfems_section_main', [
            'key' => 'anticipo_ore_prenotazione',
            'min' => 0,
            'max' => 720,
            'step'=> 1,
            'desc'=> 'Example: 48 = do not show sessions with notice < 48 hours.'
        ]);

        add_settings_field('consenti_annullamento', __('Allow booking cancellation', 'mc-ems'), [__CLASS__, 'field_checkbox'], self::OPTION_KEY, 'nfems_section_main', [
            'key' => 'consenti_annullamento',
            'desc'=> 'If disabled, the user will not be able to cancel from the front-end.'
        ]);

        add_settings_field('annullamento_ore', __('Cancellation allowed up to (hours)', 'mc-ems'), [__CLASS__, 'field_number'], self::OPTION_KEY, 'nfems_section_main', [
            'key' => 'annullamento_ore',
            'min' => 0,
            'max' => 720,
            'step'=> 1,
            'desc'=> __('Example: 48 = cancellation allowed only if more than 48 hours remain.', 'mc-ems')
        ]);

        // Course access settings
        add_settings_section('nfems_section_gate', __('Course access settings', 'mc-ems'), function () {
            echo '<p class="description">Define how long a booking remains valid for course access after the session time.</p>';
        }, self::OPTION_KEY);

        // Combined (value + unit) field for better UX.
        add_settings_field('tutor_gate_booking_expiry_combo', __('Booking validity after session', 'mc-ems'), [__CLASS__, 'field_booking_expiry_combo'], self::OPTION_KEY, 'nfems_section_gate', [
            'value_key' => 'tutor_gate_booking_expiry_value',
            'unit_key'  => 'tutor_gate_booking_expiry_unit',
            'min'       => 0,
            'max'       => 100000,
            'step'      => 1,
            'desc'      => '0 = never expires.'
        ]);

        add_settings_field('tutor_gate_course_ids', __('Protected courses', 'mc-ems'), [__CLASS__, 'field_course_multiselect'], self::OPTION_KEY, 'nfems_section_gate', [
            'key'  => 'tutor_gate_course_ids',
            'desc' => __('If you select one or more courses, the course access gate will apply only to those courses. If left empty, the gate applies to all Tutor LMS courses.', 'mc-ems'),
        ]);


        // Pages
        add_settings_section('nfems_section_pages', __('Pages', 'mc-ems'), function () {
            echo '<p class="description">Select the pages used by MC-EMS for front-end navigation.</p>';
        }, self::OPTION_KEY);

        add_settings_field('booking_page_id', __('Booking page (calendar)', 'mc-ems'), [__CLASS__, 'field_page_dropdown_clear'], self::OPTION_KEY, 'nfems_section_pages', [
            'key'  => 'booking_page_id',
            'desc' => __('Choose the page where you placed the [mcems_book_exam] shortcode. The plugin will use this to generate dynamic links to the booking calendar.', 'mc-ems'),
        ]);


        add_settings_field('manage_booking_page_id', __('Manage-booking page', 'mc-ems'), [__CLASS__, 'field_page_dropdown_clear'], self::OPTION_KEY, 'nfems_section_pages', [
            'key'  => 'manage_booking_page_id',
            'desc' => __('Choose the page where you placed the [mcems_manage_booking] shortcode. The plugin will use this to generate dynamic links to the “Manage booking” page.', 'mc-ems'),
        ]);

    }

    
    /**
     * AJAX: search pages by title (admin only).
     * Returns: {success:true,data:[{id,title,status}]}
     */
    public static function ajax_search_pages(): void {
        if (!current_user_can('manage_options')) {
            wp_send_json_error(['message' => 'forbidden'], 403);
        }
        check_ajax_referer('mcems_search_pages', 'nonce');

        $q = isset($_REQUEST['q']) ? sanitize_text_field(wp_unslash($_REQUEST['q'])) : '';
        $q = trim($q);

        $results = [];
        if ($q !== '') {
            $posts = get_posts([
                'post_type'      => 'page',
                'post_status'    => ['publish','private','draft'],
                's'              => $q,
                'posts_per_page' => 20,
                'orderby'        => 'title',
                'order'          => 'ASC',
            ]);
            foreach ($posts as $p) {
                $title = trim((string) get_the_title($p));
                if ($title === '') $title = '(no title)';
                $results[] = [
                    'id'     => (int) $p->ID,
                    'title'  => $title,
                    'status' => (string) $p->post_status,
                ];
            }
        }

        wp_send_json_success($results);
    }

public static function sanitize($input): array {
        $out = self::get();

        // Course access gate: booking expiry
        if (isset($input['tutor_gate_booking_expiry_value'])) {
            $out['tutor_gate_booking_expiry_value'] = max(0, min(100000, (int) $input['tutor_gate_booking_expiry_value']));
        }
        if (isset($input['tutor_gate_booking_expiry_unit'])) {
            $u = (string) $input['tutor_gate_booking_expiry_unit'];
            $out['tutor_gate_booking_expiry_unit'] = in_array($u, ['minutes','hours'], true) ? $u : 'hours';
        }
        // Course access gate: protected courses
        if (isset($input['tutor_gate_course_ids'])) {
            $ids = $input['tutor_gate_course_ids'];
            if (!is_array($ids)) $ids = [];
            $clean = [];
            foreach ($ids as $id) {
                $id = absint($id);
                if ($id > 0) $clean[] = $id;
            }
            $clean = array_values(array_unique($clean));

            // If Tutor LMS courses exist, keep only valid published courses
            if (class_exists('NFEMS_Tutor') && method_exists('NFEMS_Tutor', 'get_courses')) {
                $valid = array_map('intval', array_keys(NFEMS_Tutor::get_courses()));
                $clean = array_values(array_intersect($clean, $valid));
            }

            $out['tutor_gate_course_ids'] = $clean;
        }



        if (isset($input['anticipo_ore_prenotazione'])) $out['anticipo_ore_prenotazione'] = max(0, min(720, (int) $input['anticipo_ore_prenotazione']));
        $out['consenti_annullamento'] = !empty($input['consenti_annullamento']) ? 1 : 0;
        if (isset($input['annullamento_ore'])) $out['annullamento_ore'] = max(0, min(720, (int) $input['annullamento_ore']));

        if (isset($input['booking_page_id'])) {
            $pid = absint($input['booking_page_id']);
            if ($pid > 0) {
                $p = get_post($pid);
                $out['booking_page_id'] = ($p && $p->post_type === 'page') ? $pid : 0;
            } else {
                $out['booking_page_id'] = 0;
            }
        
        
        }

        if (isset($input['manage_booking_page_id'])) {
            $pid = absint($input['manage_booking_page_id']);
            if ($pid > 0) {
                $p = get_post($pid);
                $out['manage_booking_page_id'] = ($p && $p->post_type === 'page') ? $pid : 0;
            } else {
                $out['manage_booking_page_id'] = 0;
            }
        }

        return $out;
    }

    
    private static function render_only_sections(array $section_ids): void {
        global $wp_settings_sections, $wp_settings_fields;

        $page = self::OPTION_KEY;
        if (empty($wp_settings_sections[$page])) return;

        foreach ($wp_settings_sections[$page] as $section_id => $section) {
            if (!in_array($section_id, $section_ids, true)) continue;

            if ($section['title']) {
                echo '<h2>' . esc_html($section['title']) . '</h2>';
            }
            if ($section['callback']) {
                call_user_func($section['callback'], $section);
            }

            echo '<table class="form-table" role="presentation">';
            if (!empty($wp_settings_fields[$page][$section_id])) {
                foreach ((array) $wp_settings_fields[$page][$section_id] as $field) {
                    echo '<tr>';
                    echo '<th scope="row">';
                    if (!empty($field['args']['label_for'])) {
                        echo '<label for="' . esc_attr($field['args']['label_for']) . '">' . esc_html($field['title']) . '</label>';
                    } else {
                        echo esc_html($field['title']);
                    }
                    echo '</th>';
                    echo '<td>';
                    call_user_func($field['callback'], $field['args']);
                    echo '</td>';
                    echo '</tr>';
                }
            }
            echo '</table>';
        }
    }


    public static function render(): void {
    if (!current_user_can('manage_options')) {
        wp_die(esc_html__('Insufficient permissions.', 'mc-ems'), 403);
    }

    $tab = isset($_GET['tab']) ? sanitize_key((string) $_GET['tab']) : 'shortcodes';
    $allowed = ['shortcodes','bookings','course_access','pages'];
    if (!in_array($tab, $allowed, true)) $tab = 'shortcodes';

    echo '<div class="wrap">';
    echo '<h1>' . esc_html__('MC-EMS Settings', 'mc-ems') . '</h1>';

    $base_url = admin_url('options-general.php?page=nfems-settings');
    $tabs = [
        'shortcodes'    => __('Shortcodes', 'mc-ems'),
        'bookings'      => __('Bookings settings', 'mc-ems'),
        'course_access' => __('Course access settings', 'mc-ems'),
        'pages'         => __('Pages', 'mc-ems'),
    ];

    echo '<h2 class="nav-tab-wrapper" style="margin-top:12px;">';
    foreach ($tabs as $key => $label) {
        $url = esc_url(add_query_arg(['page' => 'nfems-settings', 'tab' => $key], admin_url('options-general.php')));
        $cls = ($tab === $key) ? 'nav-tab nav-tab-active' : 'nav-tab';
        echo '<a class="' . esc_attr($cls) . '" href="' . $url . '">' . esc_html($label) . '</a>';
    }
    echo '</h2>';

    if ($tab === 'shortcodes') {
        $premium_active = defined('EMS_PREMIUM_VERSION') || class_exists('EMS_Premium_Bootstrap');

        echo '<div style="margin:16px 0;padding:14px;border:1px solid #e5e7eb;border-radius:12px;background:#fff;">';
        echo '<h2 style="margin:0 0 10px 0;">' . esc_html__('Available shortcodes', 'mc-ems') . '</h2>';
        echo '<table class="widefat striped" style="margin:0;">';
        echo '<thead><tr><th style="width:260px;">Shortcode</th><th>' . esc_html__('Description', 'mc-ems') . '</th><th style="width:140px;">' . esc_html__('Availability', 'mc-ems') . '</th></tr></thead><tbody>';

        echo '<tr><td><code>[mcems_book_exam]</code></td><td>' . esc_html__('Session booking (select course → calendar → choose session).', 'mc-ems') . '</td><td><span style="font-weight:800;color:#067647;">' . esc_html__('Base', 'mc-ems') . '</span></td></tr>';
        echo '<tr><td><code>[mcems_manage_booking]</code></td><td>' . esc_html__('Shows the logged-in user bookings and allows cancellation.', 'mc-ems') . '</td><td><span style="font-weight:800;color:#067647;">' . esc_html__('Base', 'mc-ems') . '</span></td></tr>';
        echo '<tr><td><code>[mcems_sessions_calendar]</code></td><td>' . esc_html__('Calendar to assign invigilators to sessions.', 'mc-ems') . '</td><td><span style="font-weight:800;color:#067647;">' . esc_html__('Base', 'mc-ems') . '</span></td></tr>';

        $tag = $premium_active
            ? '<span style="display:inline-flex;align-items:center;gap:6px;padding:3px 10px;border-radius:999px;background:#e8f0fe;color:#1a73e8;font-weight:900;font-size:12px;">' . esc_html__('Premium active', 'mc-ems') . '</span>'
            : '<span style="display:inline-flex;align-items:center;gap:6px;padding:3px 10px;border-radius:999px;background:#fffbfa;color:#b42318;font-weight:900;font-size:12px;">' . esc_html__('🔒 Premium', 'mc-ems') . '</span>';

        echo '<tr><td><code>[mcems_bookings_list]</code></td><td>' . esc_html__('Full bookings list (with filters/search). Available only with MC-EMS Premium.', 'mc-ems') . '</td><td>' . $tag . '</td></tr>';

        echo '</tbody></table>';
        echo '</div>';
        echo '</div>'; // wrap
        return;
    }

    echo '<form method="post" action="options.php">';
    settings_fields(self::OPTION_KEY);

    if ($tab === 'bookings') {
        self::render_only_sections(['nfems_section_main']);
    } elseif ($tab === 'course_access') {
        self::render_only_sections(['nfems_section_gate']);
    } elseif ($tab === 'pages') {
        self::render_only_sections(['nfems_section_pages']);
    }

    submit_button();
    echo '</form>';
    echo '</div>';
}

    
    /**
     * One-bar searchable page picker (single input).
     * - The visible input acts as both search and selection.
     * - A hidden input stores the selected page ID.
     */
    
    /**
     * Multi-select Tutor LMS courses with a simple search filter (client-side).
     */
    public static function field_course_multiselect(array $args): void {
        $key  = (string) ($args['key'] ?? '');
        $desc = (string) ($args['desc'] ?? '');
        $opt  = self::get();
        $sel  = $opt[$key] ?? [];
        $sel  = is_array($sel) ? array_map('absint', $sel) : [];
        $sel  = array_values(array_unique(array_filter($sel)));

        $courses = [];
        if (class_exists('NFEMS_Tutor') && method_exists('NFEMS_Tutor', 'get_courses')) {
            $courses = NFEMS_Tutor::get_courses();
        }

        $id_filter = 'nfems_course_filter_' . $key;
        $id_select = 'nfems_course_select_' . $key;

        echo '<div style="max-width:560px">';
        echo '<input type="text" id="'.esc_attr($id_filter).'" placeholder="Search course…" style="width:100%;max-width:520px;padding:8px 10px;border-radius:10px;border:1px solid #d0d5dd;margin-bottom:8px;">';

        if (!$courses) {
            echo '<p><em>No published Tutor LMS course found.</em></p>';
        } else {
            echo '<select id="'.esc_attr($id_select).'" name="'.esc_attr(self::OPTION_KEY).'['.esc_attr($key).'][]" multiple size="10" style="width:100%;max-width:520px;border-radius:10px;border:1px solid #d0d5dd;padding:6px;">';
            foreach ($courses as $cid => $title) {
                $cid = (int) $cid;
                $label = $title . ' (#' . $cid . ')';
                printf(
                    '<option value="%d"%s>%s</option>',
                    $cid,
                    in_array($cid, $sel, true) ? ' selected' : '',
                    esc_html($label)
                );
            }
            echo '</select>';
            if ($desc) {
                echo '<p class="description" style="margin-top:8px;">'.esc_html($desc).'</p>';
            }
            echo '<p class="description">Tip: hold CTRL / ⌘ to select multiple courses.</p>';
        }

        echo '<script>(function(){var input=document.getElementById("'.esc_js($id_filter).'");var sel=document.getElementById("'.esc_js($id_select).'");if(!input||!sel)return;var opts=Array.prototype.slice.call(sel.options).map(function(o){return {el:o,text:(o.text||"").toLowerCase()};});input.addEventListener("input",function(){var q=(input.value||"").toLowerCase().trim();opts.forEach(function(o){o.el.style.display=(!q||o.text.indexOf(q)!==-1)?"":"none";});});})();</script>';

        echo '</div>';
    }


    public static function field_page_dropdown_clear($args): void {
        $o    = self::get();
        $key  = (string) ($args['key'] ?? '');
        $desc = (string) ($args['desc'] ?? '');
        $val  = absint($o[$key] ?? 0);

        $name = self::OPTION_KEY . '[' . $key . ']';
        $select_id = 'mcems_page_select_' . $key;

        echo '<div style="max-width:520px; display:flex; gap:10px; align-items:center; flex-wrap:wrap;">';

        // Native WP dropdown (most stable).
        wp_dropdown_pages([
            'name'              => $name,
            'id'                => $select_id,
            'selected'          => $val,
            'show_option_none'  => '— Select page —',
            'option_none_value' => '0',
            'post_status'       => ['publish','private','draft'],
        ]);

        // Clear button (sets to "none")
        echo '<button type="button" class="button" onclick="(function(){var s=document.getElementById(\'' . esc_js($select_id) . '\'); if(s){s.value=\'0\'; if(document.createEvent){var e=document.createEvent(\'HTMLEvents\'); e.initEvent(\'change\',true,false); s.dispatchEvent(e);} }})();">Clear</button>';

        echo '</div>';

        if ($desc) {
            echo '<p class="description" style="margin-top:8px;">' . esc_html($desc) . '</p>';
        }
    }

public static function field_page_combobox($args): void {
        $o    = self::get();
        $key  = (string) ($args['key'] ?? '');
        $desc = (string) ($args['desc'] ?? '');
        $val  = absint($o[$key] ?? 0);

        $input_id  = 'mcems_page_picker_' . $key;
        $hidden_id = 'mcems_page_picker_hidden_' . $key;

        $selected_title = '';
        if ($val > 0) {
            $p = get_post($val);
            if ($p && $p->post_type === 'page') {
                $selected_title = trim((string) get_the_title($p));
            }
        }

        // Build a safe JSON payload embedded in a <script type="application/json"> tag.
        // This avoids admin-ajax issues and escaping/JSON.parse problems.
        $pages = get_posts([
            'post_type'      => 'page',
            'post_status'    => ['publish','private','draft'],
            'posts_per_page' => 5000,
            'orderby'        => 'title',
            'order'          => 'ASC',
            'fields'         => 'ids',
        ]);

        $items = [];
        foreach ($pages as $pid) {
            $title = trim((string) get_the_title($pid));
            if ($title === '') $title = '(no title)';
            $status = (string) get_post_status($pid);
            $items[] = ['id' => (int) $pid, 'title' => $title, 'status' => $status];
        }

        $json = wp_json_encode($items, JSON_UNESCAPED_UNICODE);

        echo '<div class="mcems-page-picker" style="max-width:520px; position:relative;" data-key="' . esc_attr($key) . '">';
        echo '  <div style="position:relative; max-width:520px;">';
        echo '    <input type="text" id="' . esc_attr($input_id) . '" class="regular-text mcems-page-picker-input" autocomplete="off" ';
        echo '      placeholder="Search & select a page…" value="' . esc_attr($selected_title) . '" style="width:100%;max-width:520px;padding-right:38px;" />';
        echo '    <button type="button" class="button-link mcems-page-picker-clear" aria-label="Clear selection" ';
        echo '      style="position:absolute; right:10px; top:50%; transform:translateY(-50%); width:22px; height:22px; line-height:22px; text-align:center; border-radius:999px; text-decoration:none; color:#6b7280;">×</button>';
        echo '  </div>';
        echo '  <input type="hidden" id="' . esc_attr($hidden_id) . '" class="mcems-page-picker-value" name="' . esc_attr(self::OPTION_KEY . '[' . $key . ']') . '" value="' . esc_attr($val) . '" />';
        echo '  <div class="mcems-page-picker-list" style="display:none; position:absolute; z-index:9999; left:0; right:0; margin-top:6px; background:#fff; border:1px solid #c3c4c7; border-radius:10px; overflow:hidden; box-shadow:0 8px 24px rgba(0,0,0,.08); max-height:260px; overflow-y:auto;"></div>';
        echo '  <script type="application/json" class="mcems-pages-json">' . $json . '</script>';
        if ($desc) echo '<p class="description" style="margin-top:8px;">' . esc_html($desc) . '</p>';
        echo '</div>';
    }


    /**
     * Combined input for booking expiry: number + unit in one line.
     * Stores into two option keys: value_key and unit_key.
     */
    public static function field_booking_expiry_combo(array $args): void {
        $o = self::get();
        $value_key = (string) ($args['value_key'] ?? '');
        $unit_key  = (string) ($args['unit_key'] ?? '');
        $min = (int) ($args['min'] ?? 0);
        $max = (int) ($args['max'] ?? 100000);
        $step= (int) ($args['step'] ?? 1);
        $desc= (string) ($args['desc'] ?? '');

        $val = isset($o[$value_key]) ? (int) $o[$value_key] : 0;
        $unit = isset($o[$unit_key]) ? (string) $o[$unit_key] : 'hours';
        if (!in_array($unit, ['minutes','hours'], true)) $unit = 'hours';

        echo '<div style="display:flex; gap:10px; align-items:center; flex-wrap:wrap;">';
        printf(
            '<input type="number" name="%s[%s]" value="%d" min="%d" max="%d" step="%d" style="width:120px;" />',
            esc_attr(self::OPTION_KEY),
            esc_attr($value_key),
            (int) $val,
            (int) $min,
            (int) $max,
            (int) $step
        );
        echo '<select name="' . esc_attr(self::OPTION_KEY) . '[' . esc_attr($unit_key) . ']" style="min-width:160px;">';
        echo '<option value="minutes"' . selected($unit, 'minutes', false) . '>Minutes</option>';
        echo '<option value="hours"' . selected($unit, 'hours', false) . '>Hours</option>';
        echo '</select>';
        echo '</div>';
        if ($desc) {
            echo '<p class="description" style="margin-top:6px;">' . esc_html($desc) . '</p>';
        }
    }

    /**
     * Prints admin JS once to enable the one-bar page picker.
     */
    public static function print_admin_searchable_dropdown_js(): void {
        $screen = function_exists('get_current_screen') ? get_current_screen() : null;
        if (!$screen) return;
        if (strpos((string)$screen->id, 'nfems-settings') === false) return;
        ?>
        <script>
        (function(){
            function qsa(sel, ctx){ return Array.prototype.slice.call((ctx||document).querySelectorAll(sel)); }

            function closeAll(){
                qsa('.mcems-page-picker-list').forEach(function(el){
                    el.style.display='none';
                    el.innerHTML='';
                });
            }

            function escapeHtml(s){
                return (s||'').replace(/&/g,'&amp;').replace(/</g,'&lt;').replace(/>/g,'&gt;').replace(/"/g,'&quot;');
            }

            function render(listEl, items){
                if(!items || !items.length){
                    listEl.innerHTML = '<div style="padding:10px 12px; color:#6b7280;">No matches</div>';
                    listEl.style.display='block';
                    return;
                }
                var html = '';
                items.forEach(function(it, idx){
                    if(idx === 0){
                        html += '';
                    }
                    var label = escapeHtml(it.title || '');
                    var meta = it.status ? ('<span style="color:#6b7280; font-size:12px;"> ('+escapeHtml(it.status)+')</span>') : '';
                    html += '<div class="mcems-page-picker-item" data-id="'+it.id+'" data-title="'+label+'" style="padding:10px 12px; cursor:pointer; border-top:1px solid #f0f0f1;">'+label+meta+'</div>';
                });
                listEl.innerHTML = html;
                listEl.style.display='block';
            }

            function debounce(fn, wait){
                var t=null;
                return function(){
                    var args=arguments, ctx=this;
                    clearTimeout(t);
                    t=setTimeout(function(){ fn.apply(ctx,args); }, wait);
                };
            }

            function initPicker(root){
                var input  = root.querySelector('.mcems-page-picker-input');
                var hidden = root.querySelector('.mcems-page-picker-value');
                var listEl = root.querySelector('.mcems-page-picker-list');
                var clearBtn = root.querySelector('.mcems-page-picker-clear');
                var jsonEl = root.querySelector('.mcems-pages-json');
                if(!input || !hidden || !listEl || !jsonEl) return;

                var pages = [];
                try{
                    pages = JSON.parse(jsonEl.textContent || '[]') || [];
                }catch(e){
                    pages = [];
                }

                function setSelected(id, title){
                    hidden.value = String(id||0);
                    input.value = title || '';
                    closeAll();
                }

                if(clearBtn){
                    clearBtn.addEventListener('click', function(e){
                        e.preventDefault();
                        setSelected(0, '');
                        input.focus();
                    });
                }

                var doSearch = debounce(function(){
                    var q = (input.value || '').trim().toLowerCase();
                    if(!q){
                        closeAll();
                        return;
                    }
                    var items = pages.filter(function(p){
                        return (p.title||'').toLowerCase().indexOf(q) !== -1;
                    }).slice(0, 20);
                    render(listEl, items);
                }, 120);

                input.addEventListener('input', function(){
                    hidden.value = hidden.value || '0'; // keep
                    doSearch();
                });

                input.addEventListener('focus', function(){
                    if((input.value||'').trim().length){
                        doSearch();
                    }
                });

                listEl.addEventListener('click', function(ev){
                    var item = ev.target.closest ? ev.target.closest('.mcems-page-picker-item') : null;
                    if(!item) return;
                    var id = parseInt(item.getAttribute('data-id')||'0',10);
                    var title = item.getAttribute('data-title') || '';
                    setSelected(id, title);
                });

                document.addEventListener('click', function(e){
                    if(!root.contains(e.target)){
                        closeAll();
                    }
                });
            }

            document.addEventListener('DOMContentLoaded', function(){
                qsa('.mcems-page-picker').forEach(initPicker);
            });
        })();
        </script>
        <?php
    }


public static function field_number($args): void {
        $o = self::get();
        $key = $args['key'];
        $min = (int) ($args['min'] ?? 0);
        $max = (int) ($args['max'] ?? 9999);
        $step= (int) ($args['step'] ?? 1);
        $desc= (string) ($args['desc'] ?? '');
        $val = (int) ($o[$key] ?? 0);

        printf(
            '<input type="number" name="%s[%s]" value="%d" min="%d" max="%d" step="%d" />',
            esc_attr(self::OPTION_KEY),
            esc_attr($key),
            $val,
            $min,
            $max,
            $step
        );
        if ($desc) echo '<p class="description">'.esc_html($desc).'</p>';
    }

    public static function field_select($args): void {
        $o = self::get();
        $key = (string) ($args['key'] ?? '');
        $options = (array) ($args['options'] ?? []);
        $desc= (string) ($args['desc'] ?? '');
        $val = (string) ($o[$key] ?? '');

        echo '<select name="' . esc_attr(self::OPTION_KEY) . '[' . esc_attr($key) . ']">';
        foreach ($options as $k => $label) {
            $k = (string) $k;
            $label = (string) $label;
            printf('<option value="%s" %s>%s</option>', esc_attr($k), selected($val, $k, false), esc_html($label));
        }
        echo '</select>';
        if ($desc) echo '<p class="description">' . esc_html($desc) . '</p>';
    }

    public static function field_checkbox($args): void {
        $o = self::get();
        $key = $args['key'];
        $desc= (string) ($args['desc'] ?? '');
        $val = !empty($o[$key]) ? 1 : 0;

        printf(
            '<label><input type="checkbox" name="%s[%s]" value="1" %s /> %s</label>',
            esc_attr(self::OPTION_KEY),
            esc_attr($key),
            checked($val, 1, false),
            esc_html($desc)
        );
    }
}
