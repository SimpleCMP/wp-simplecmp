<?php

namespace SimpleCMP\WpSimpleCmp\Admin\Pages;

use SimpleCMP\WpSimpleCmp\Admin\SetupNotice;
use SimpleCMP\WpSimpleCmp\Core\Capability;
use SimpleCMP\WpSimpleCmp\Database\Repositories\DetectionRepository;
use SimpleCMP\WpSimpleCmp\Database\Repositories\ManagedTrackerRepository;
use SimpleCMP\WpSimpleCmp\Database\Repositories\ServiceRepository;
use SimpleCMP\WpSimpleCmp\Database\Repositories\ThemeRepository;
use SimpleCMP\WpSimpleCmp\Frontend\ThemeStyles;
use SimpleCMP\WpSimpleCmp\Library\ServicesLibrary;
use SimpleCMP\WpSimpleCmp\Service\DetectionListPresenter;
use SimpleCMP\WpSimpleCmp\Service\EffectiveSettingsResolver;
use SimpleCMP\WpSimpleCmp\Service\PublishService;
use SimpleCMP\WpSimpleCmp\Service\ServiceCurator;
use SimpleCMP\WpSimpleCmp\Tracker\TrackerRegistry;
use SimpleCMP\WpSimpleCmp\Support\Request;

/**
 * Setup assistant: links → scan → services → analytics → design →
 * check and publish. Every step writes to the draft like the regular
 * pages; only the last one publishes.
 */
final class SetupWizardPage
{
    /** Banner layouts offered in the design step (as in the TYPO3 extension). */
    private const LAYOUTS = ['bottom-right', 'bottom-full', 'top-full', 'middle-center'];

    /** @return array<string, string> step key => title */
    private static function steps(): array
    {
        return [
            'basics' => __('Links', 'simplecmp'),
            'scan' => __('Scan', 'simplecmp'),
            'services' => __('Services', 'simplecmp'),
            'trackers' => __('Analytics', 'simplecmp'),
            'design' => __('Design', 'simplecmp'),
            'publish' => __('Check and publish', 'simplecmp'),
        ];
    }

    /** Runs before the page is printed (load-* hook), so saves can redirect. */
    public static function handlePost(): void
    {
        if (!Request::isPost() || !current_user_can(Capability::MANAGE)) {
            return;
        }
        $step = (string) Request::post('simplecmp_step');
        if (!isset(self::steps()[$step]) || !wp_verify_nonce(Request::post('_wpnonce'), 'simplecmp_setup_' . $step)) {
            return;
        }

        switch ($step) {
            case 'basics':
                SettingsPage::updateValues([
                    'privacy_policy_url' => self::pageOrUrl('privacy'),
                    'imprint_url' => self::pageOrUrl('imprint'),
                    'regime_default' => Request::post('regime_default', 'opt-in'),
                ]);
                break;
            case 'services':
                $curator = new ServiceCurator();
                foreach (Request::postIds('adopt') as $index) {
                    $serviceId = (string) (self::libraryIdsFromPost()[$index] ?? '');
                    if ($serviceId !== '') {
                        $curator->adoptFromLibrary($serviceId);
                    }
                }
                break;
            case 'trackers':
                // The tracker form prints its own notices; nothing to redirect.
                return;
            case 'design':
                self::saveDesign();
                break;
            case 'publish':
                SettingsPage::updateValues(['enabled' => '1', 'universal_blocking_enabled' => '1']);
                PublishService::publish('setup', get_current_user_id(), __('Setup assistant', 'simplecmp'));
                SetupNotice::markCompleted();
                wp_safe_redirect(admin_url('admin.php?page=simplecmp&simplecmp_done=published'));
                exit;
        }

        $keys = array_keys(self::steps());
        $next = $keys[array_search($step, $keys, true) + 1] ?? 'publish';
        wp_safe_redirect(admin_url('admin.php?page=simplecmp-setup&step=' . $next));
        exit;
    }

    public static function render(): void
    {
        $steps = self::steps();
        $step = Request::get('step', 'basics');
        if (!isset($steps[$step])) {
            $step = 'basics';
        }

        echo '<div class="wrap simplecmp-wizard">';
        echo '<h1>' . esc_html__('Set up SimpleCMP', 'simplecmp') . '</h1>';

        echo '<ol class="simplecmp-steps">';
        $reached = true;
        foreach ($steps as $key => $title) {
            $class = $key === $step ? 'is-current' : ($reached ? 'is-done' : '');
            echo '<li class="' . esc_attr($class) . '"' . ($key === $step ? ' aria-current="step"' : '') . '>'
                . ($reached && $key !== $step ? '<a href="' . esc_url(admin_url('admin.php?page=simplecmp-setup&step=' . $key)) . '">' . esc_html($title) . '</a>' : esc_html($title))
                . '</li>';
            if ($key === $step) {
                $reached = false;
            }
        }
        echo '</ol>';

        echo '<div class="simplecmp-card">';
        switch ($step) {
            case 'basics':
                self::renderBasics();
                break;
            case 'scan':
                self::renderScan();
                break;
            case 'services':
                self::renderServices();
                break;
            case 'trackers':
                self::renderTrackers();
                break;
            case 'design':
                self::renderDesign();
                break;
            case 'publish':
                self::renderPublish();
                break;
        }
        echo '</div></div>';
    }

    private static function renderBasics(): void
    {
        $resolver = new EffectiveSettingsResolver();
        echo '<h2>' . esc_html__('Step 1: Links in the banner', 'simplecmp') . '</h2>';
        echo '<p>' . esc_html__('The banner links to your privacy policy and imprint, so visitors can read who processes their data before they decide.', 'simplecmp') . '</p>';
        self::formStart('basics');
        echo '<table class="form-table" role="presentation">';
        self::pageSelect('privacy', __('Privacy policy', 'simplecmp'), (string) $resolver->get('simplecmp_privacy_policy_url', ''), (int) get_option('wp_page_for_privacy_policy'));
        self::pageSelect('imprint', __('Imprint (legal notice)', 'simplecmp'), (string) $resolver->get('simplecmp_imprint_url', ''), self::guessImprintPage());
        $regime = (string) $resolver->get('simplecmp_regime_default', 'opt-in');
        echo '<tr><th scope="row">' . esc_html__('Consent model', 'simplecmp') . '</th><td><fieldset>';
        foreach (\SimpleCMP\WpSimpleCmp\Service\SettingLabels::fields()['regime_default']['options'] as $value => $label) {
            if ($value === 'none') {
                continue;
            }
            echo '<label><input type="radio" name="regime_default" value="' . esc_attr($value) . '"' . checked($regime, $value, false) . '> ' . esc_html($label) . '</label><br>';
        }
        echo '<p class="description">' . esc_html__('Choose opt-in if your visitors come from the EU.', 'simplecmp') . '</p></fieldset></td></tr>';
        echo '</table>';
        self::formEnd(__('Save and continue', 'simplecmp'));
    }

    private static function renderScan(): void
    {
        echo '<h2>' . esc_html__('Step 2: Scan your website', 'simplecmp') . '</h2>';
        echo '<p>' . esc_html__('SimpleCMP now opens your pages one after the other in a hidden frame and notes every embed, script and cookie from other providers. Keep this tab open; it takes a few seconds per page.', 'simplecmp') . '</p>';
        DiscoverPage::renderSweep(true);
        $next = admin_url('admin.php?page=simplecmp-setup&step=services');
        echo '<p><a class="button button-primary" id="simplecmp-scan-next" href="' . esc_url($next) . '" aria-disabled="true">' . esc_html__('Continue', 'simplecmp') . '</a> '
            . '<a href="' . esc_url($next) . '">' . esc_html__('Skip the scan', 'simplecmp') . '</a></p>';
        wp_print_inline_script_tag('(function(){var n=document.getElementById("simplecmp-scan-next");n.classList.add("disabled");'
            . 'document.addEventListener("simplecmp-discover-done",function(){n.classList.remove("disabled");n.removeAttribute("aria-disabled");n.focus();});})();');
    }

    private static function renderServices(): void
    {
        global $wpdb;
        echo '<h2>' . esc_html__('Step 3: Services', 'simplecmp') . '</h2>';
        echo '<p>' . esc_html__('These providers were found on your website. Each one becomes a service visitors can agree to; until they do, its content stays blocked.', 'simplecmp') . '</p>';

        $library = new ServicesLibrary();
        $presenter = new DetectionListPresenter();
        $serviceRepo = new ServiceRepository($wpdb);
        $found = [];
        $unknown = 0;
        foreach ((new DetectionRepository($wpdb))->findAll(['dismissed' => false, 'limit' => 500]) as $detection) {
            $state = $presenter->determineState($detection);
            if ($state === 'unknown') {
                $unknown++;
                continue;
            }
            if ($state !== 'recognised') {
                continue;
            }
            $id = $presenter->bestLibraryMatch($detection);
            if ($id === null || $serviceRepo->findByServiceId($id)) {
                continue;
            }
            $found[$id][] = (string) (wp_parse_url((string) ($detection->page_url ?? ''), PHP_URL_PATH) ?: '/');
        }

        $existing = $serviceRepo->findAll();
        if ($existing !== []) {
            echo '<p><strong>' . esc_html__('Already set up:', 'simplecmp') . '</strong> '
                . esc_html(implode(', ', array_map(static fn(object $s): string => (string) $s->name, $existing))) . '</p>';
        }

        self::formStart('services');
        if ($found === []) {
            echo '<p>' . esc_html__('No further providers from the library were found.', 'simplecmp') . '</p>';
        } else {
            echo '<table class="wp-list-table widefat striped"><thead><tr><th class="check-column"></th><th>' . esc_html__('Service', 'simplecmp') . '</th><th>' . esc_html__('Provider', 'simplecmp') . '</th><th>' . esc_html__('Found on', 'simplecmp') . '</th></tr></thead><tbody>';
            $index = 1; // Request::postIds() drops 0
            foreach ($found as $id => $pages) {
                $entry = $library->find($id) ?? ['name' => $id];
                $vendor = is_array($entry['vendor'] ?? null) ? ($entry['vendor']['name'] ?? '') : (string) ($entry['vendor'] ?? '');
                echo '<tr><th class="check-column"><input type="checkbox" name="adopt[]" value="' . (int) $index . '" id="simplecmp-adopt-' . (int) $index . '" checked></th>'
                    . '<td><label for="simplecmp-adopt-' . (int) $index . '"><strong>' . esc_html((string) ($entry['name'] ?? $id)) . '</strong></label>'
                    . '<input type="hidden" name="library_ids[' . (int) $index . ']" value="' . esc_attr($id) . '"></td>'
                    . '<td>' . esc_html($vendor) . '</td>'
                    . '<td>' . esc_html(implode(', ', array_slice(array_values(array_unique($pages)), 0, 3))) . '</td></tr>';
                $index++;
            }
            echo '</tbody></table>';
        }
        if ($unknown > 0) {
            echo '<p>' . esc_html(sprintf(
                /* translators: %d: number of items */
                _n('%d item is not in the library. You can add it later as your own service under Detections.', '%d items are not in the library. You can add them later as your own services under Detections.', $unknown, 'simplecmp'),
                $unknown
            )) . '</p>';
        }
        echo '<p>' . esc_html__('Missing something, such as a video or map that is not on any page yet? Add it from the library at any time.', 'simplecmp') . ' <a href="' . esc_url(admin_url('admin.php?page=simplecmp-library')) . '" target="_blank" rel="noopener">' . esc_html__('Open the library', 'simplecmp') . '</a></p>';
        self::formEnd($found === [] ? __('Continue', 'simplecmp') : __('Add the selected services and continue', 'simplecmp'));
    }

    private static function renderTrackers(): void
    {
        global $wpdb;
        echo '<h2>' . esc_html__('Step 4: Analytics and marketing tags (optional)', 'simplecmp') . '</h2>';
        echo '<p>' . esc_html__('Do you use Google Analytics, Google Tag Manager, Matomo, the Meta Pixel or Microsoft Advertising? Enter the ID here instead of pasting the vendor’s snippet into your theme: SimpleCMP then loads the tag only after consent and sends Google Consent Mode signals.', 'simplecmp') . '</p>';

        if (Request::isPost() && Request::post('simplecmp_step') === 'trackers' && wp_verify_nonce(Request::post('_wpnonce'), 'simplecmp_tracker_save')) {
            TrackerSetupPage::handleSave();
        }
        $trackers = (new ManagedTrackerRepository($wpdb))->findBySite('default');
        if ($trackers !== []) {
            echo '<p><strong>' . esc_html__('Set up:', 'simplecmp') . '</strong> ' . esc_html(implode(', ', array_map(static fn(object $t): string => (string) $t->tracker_type, $trackers))) . '</p>';
        }
        echo '<details' . ($trackers === [] ? '' : '') . '><summary class="button">' . esc_html__('Add a tag', 'simplecmp') . '</summary>';
        // The tracker form posts back to this step; the hidden field tells
        // handlePost() not to redirect.
        ob_start();
        TrackerSetupPage::renderForm(new TrackerRegistry(), __('Add tag', 'simplecmp'));
        $form = (string) ob_get_clean();
        echo str_replace('<form method="post">', '<form method="post"><input type="hidden" name="simplecmp_step" value="trackers">', $form); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- markup built and escaped by TrackerSetupPage::renderForm()
        echo '</details>';
        echo '<p><a class="button button-primary" href="' . esc_url(admin_url('admin.php?page=simplecmp-setup&step=design')) . '">' . esc_html__('Continue', 'simplecmp') . '</a></p>';
    }

    private static function renderDesign(): void
    {
        global $wpdb;
        $tokens = json_decode((string) (new ThemeRepository($wpdb))->getTokens('default'), true) ?: [];
        $position = ThemeStyles::LEGACY_POSITIONS[$tokens['position'] ?? ''] ?? ($tokens['position'] ?? 'bottom-right');
        $brand = $tokens['brandColor'] ?? self::themeColor() ?? '#1a73e8';
        $tone = $tokens['tone'] ?? 'sie';

        echo '<h2>' . esc_html__('Step 5: Design', 'simplecmp') . '</h2>';
        echo '<p>' . esc_html__('Choose where the banner appears and its accent colour. The preview below updates after saving; colours, frameworks and positions can be refined later under Design.', 'simplecmp') . '</p>';
        self::formStart('design');
        echo '<fieldset class="simplecmp-layouts"><legend class="screen-reader-text">' . esc_html__('Position', 'simplecmp') . '</legend>';
        $labels = [
            'bottom-right' => [__('Card bottom right', 'simplecmp'), __('Classic; works for most websites.', 'simplecmp')],
            'bottom-full' => [__('Bar at the bottom', 'simplecmp'), __('Full width at the bottom edge of the window.', 'simplecmp')],
            'top-full' => [__('Bar at the top', 'simplecmp'), __('Full width at the top edge of the window.', 'simplecmp')],
            'middle-center' => [__('Centred dialog', 'simplecmp'), __('Most noticeable; covers the page until the visitor decides.', 'simplecmp')],
        ];
        foreach (self::LAYOUTS as $layout) {
            echo '<label class="simplecmp-layout"><input type="radio" name="position" value="' . esc_attr($layout) . '"' . checked($position, $layout, false) . '> <strong>' . esc_html($labels[$layout][0]) . '</strong><br><span class="description">' . esc_html($labels[$layout][1]) . '</span></label>';
        }
        echo '</fieldset>';
        echo '<table class="form-table" role="presentation">';
        echo '<tr><th scope="row"><label for="simplecmp-brand">' . esc_html__('Accent colour', 'simplecmp') . '</label></th><td><input type="color" id="simplecmp-brand" name="brand_color" value="' . esc_attr($brand) . '">'
            . '<p class="description">' . esc_html__('Used for the buttons. Taken from your theme where possible; button text must stay readable on it.', 'simplecmp') . '</p></td></tr>';
        echo '<tr><th scope="row">' . esc_html__('Addressing visitors in German', 'simplecmp') . '</th><td>'
            . '<label><input type="radio" name="tone" value="sie"' . checked($tone, 'sie', false) . '> ' . esc_html__('Formal (Sie)', 'simplecmp') . '</label><br>'
            . '<label><input type="radio" name="tone" value="du"' . checked($tone, 'du', false) . '> ' . esc_html__('Informal (du)', 'simplecmp') . '</label></td></tr>';
        echo '</table>';
        self::formEnd(__('Save and continue', 'simplecmp'));
        echo '<p><a href="' . esc_url(\SimpleCMP\WpSimpleCmp\Frontend\Preview::url()) . '" target="_blank" rel="noopener">' . esc_html__('Open the preview in a new tab', 'simplecmp') . '</a></p>';
    }

    private static function renderPublish(): void
    {
        echo '<h2>' . esc_html__('Step 6: Check and publish', 'simplecmp') . '</h2>';
        echo '<p>' . esc_html__('This is how visitors will see the banner. The compliance check next to it tests the configuration and the rendered banner against the requirements of the GDPR, the ePrivacy rules and WCAG. Fix what is marked “Must be fixed” before you publish.', 'simplecmp') . '</p>';
        OverviewPage::renderPreviewAndCheck(__('Preview and compliance check', 'simplecmp'));
        echo '<p>' . esc_html__('Publishing switches the banner on, blocks third-party content until consent and records this configuration as the first version in the audit trail.', 'simplecmp') . '</p>';
        self::formStart('publish');
        self::formEnd(__('Publish and switch on', 'simplecmp'));
    }

    private static function formStart(string $step): void
    {
        echo '<form method="post" action="' . esc_url(admin_url('admin.php?page=simplecmp-setup&step=' . $step)) . '">';
        wp_nonce_field('simplecmp_setup_' . $step);
        echo '<input type="hidden" name="simplecmp_step" value="' . esc_attr($step) . '">';
    }

    private static function formEnd(string $label): void
    {
        submit_button($label, 'primary', 'submit', false);
        echo '</form>';
    }

    /** A page dropdown with a URL field as alternative. */
    private static function pageSelect(string $name, string $label, string $currentUrl, int $suggestedPage): void
    {
        $selectedPage = 0;
        if ($currentUrl !== '') {
            $selectedPage = url_to_postid($currentUrl);
        } elseif ($suggestedPage > 0) {
            $selectedPage = $suggestedPage;
        }
        $customUrl = $currentUrl !== '' && $selectedPage === 0 ? $currentUrl : '';
        echo '<tr><th scope="row"><label for="simplecmp-' . esc_attr($name) . '-page">' . esc_html($label) . '</label></th><td>';
        wp_dropdown_pages([
            'name' => esc_attr($name . '_page'),
            'id' => esc_attr('simplecmp-' . $name . '-page'),
            'selected' => (int) $selectedPage,
            'show_option_none' => esc_html__('— another address —', 'simplecmp'),
            'option_none_value' => '0',
            'post_status' => ['publish'],
        ]);
        echo '<br><label for="simplecmp-' . esc_attr($name) . '-url" class="screen-reader-text">' . esc_html__('Address', 'simplecmp') . '</label>'
            . '<input type="url" class="regular-text" id="simplecmp-' . esc_attr($name) . '-url" name="' . esc_attr($name) . '_url" value="' . esc_attr($customUrl) . '" placeholder="https://">'
            . '<p class="description">' . esc_html__('Choose the page, or enter the address if it is on another website.', 'simplecmp') . '</p></td></tr>';
        // The address field only matters while no page is chosen.
        wp_print_inline_script_tag('(function(){var s=document.getElementById(' . wp_json_encode('simplecmp-' . $name . '-page') . '),u=document.getElementById(' . wp_json_encode('simplecmp-' . $name . '-url') . ');'
            . 'if(!s||!u)return;function f(){u.hidden=s.value!=="0";}s.addEventListener("change",f);f();})();');
    }

    private static function pageOrUrl(string $name): string
    {
        $pageId = absint(Request::post($name . '_page'));
        if ($pageId > 0 && get_post_status($pageId) === 'publish') {
            return (string) get_permalink($pageId);
        }
        return esc_url_raw(trim(Request::post($name . '_url')));
    }

    private static function guessImprintPage(): int
    {
        foreach (['impressum', 'imprint', 'legal-notice', 'legal'] as $slug) {
            $page = get_page_by_path($slug);
            if ($page && $page->post_status === 'publish') {
                return (int) $page->ID;
            }
        }
        return 0;
    }

    /** Primary colour of a block theme's palette, if it has one. */
    private static function themeColor(): ?string
    {
        if (!function_exists('wp_get_global_settings')) {
            return null;
        }
        $palette = wp_get_global_settings(['color', 'palette', 'theme']);
        foreach (is_array($palette) ? $palette : [] as $color) {
            if (in_array($color['slug'] ?? '', ['primary', 'accent', 'accent-1'], true) && is_string($color['color'] ?? null)) {
                $hex = sanitize_hex_color($color['color']);
                // The buttons carry white text: a light brand colour (e.g.
                // the lime of Twenty Twenty-Three) would make it unreadable.
                if ($hex && ThemeStyles::contrast($hex, '#ffffff') >= 4.5) {
                    return $hex;
                }
            }
        }
        return null;
    }

    private static function saveDesign(): void
    {
        global $wpdb;
        $repo = new ThemeRepository($wpdb);
        $tokens = json_decode((string) $repo->getTokens('default'), true) ?: [];
        $position = Request::post('position');
        $tokens['position'] = in_array($position, self::LAYOUTS, true) ? $position : 'bottom-right';
        $tokens['brandColor'] = sanitize_hex_color(Request::post('brand_color')) ?: ($tokens['brandColor'] ?? '#1a73e8');
        $tokens['surfaceColor'] = $tokens['surfaceColor'] ?? '#ffffff';
        $tokens['preset'] = $tokens['preset'] ?? 'default';
        $tokens['tone'] = Request::post('tone') === 'du' ? 'du' : 'sie';
        $repo->upsert('default', (string) wp_json_encode($tokens, JSON_UNESCAPED_UNICODE));
    }

    /** @return array<int, string> row index => library service id, from the services form */
    private static function libraryIdsFromPost(): array
    {
        $raw = Request::raw('library_ids');
        $ids = [];
        foreach (is_array($raw) ? $raw : [] as $index => $id) {
            $id = (string) $id;
            if (preg_match('/^[a-z0-9][a-z0-9._-]{0,99}$/', $id) === 1) {
                $ids[(int) $index] = $id;
            }
        }
        return $ids;
    }
}
