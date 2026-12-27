<?php
// This file is part of Moodle - https://moodle.org/
//
// Moodle is free software: you can redistribute it and/or modify
// it under the terms of the GNU General Public License as published by
// the Free Software Foundation, either version 3 of the License, or
// (at your option) any later version.
//
// Moodle is distributed in the hope that it will be useful,
// but WITHOUT ANY WARRANTY; without even the implied warranty of
// MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the
// GNU General Public License for more details.
//
// You should have received a copy of the GNU General Public License
// along with Moodle.  If not, see <https://www.gnu.org/licenses/>.

// NOTE: no MOODLE_INTERNAL test here, this file may be required by behat before including /config.php.

require_once(__DIR__ . '/../../../../lib/behat/behat_base.php');

/**
 * Behat steps for the AI Usage Guard plugin.
 *
 * @package   local_aiusageguard
 * @category  test
 * @copyright 2026 Albedous Infosystem Pvt Ltd
 * @license   https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class behat_local_aiusageguard extends behat_base {
    /**
     * Returns the named selectors of this plugin, for steps like
     * 'Then I should see "12" in the "Successful requests" "local_aiusageguard > Figure"'.
     *
     * @return behat_component_named_selector[]
     */
    public static function get_exact_named_selectors(): array {
        return [
            // One figure at the top of the report, found by its label.
            new behat_component_named_selector('Figure', [
                ".//*[contains(concat(' ', normalize-space(@class), ' '), ' local_aiusageguard-figure ')]"
                    . "[./dt[normalize-space(.) = %locator%]]",
            ]),
        ];
    }

    /**
     * Opens the monthly report and checks that the user is refused for want of the capability.
     *
     * A page that refuses a user is an error page, and Behat fails any step that ends on one.
     * So this step looks at the error page itself and then leaves it.
     *
     * @Then I should be refused the monthly AI usage report
     */
    public function i_should_be_refused_the_monthly_ai_usage_report(): void {
        $session = $this->getSession();
        $session->visit($this->locate_path('/local/aiusageguard/index.php'));

        $expected = get_string(
            'nopermissions',
            'error',
            get_string('aiusageguard:viewreport', 'local_aiusageguard')
        );
        $error = $session->getPage()->find('xpath', "//div[@data-rel='fatalerror']");
        $found = $error ? $error->getText() : '';
        $session->visit($this->locate_path('/'));

        if (!str_contains($found, $expected)) {
            throw new \Behat\Mink\Exception\ExpectationException(
                'The report did not refuse the user. Expected "' . $expected . '", found "' . $found . '".',
                $session
            );
        }
    }

    /**
     * Turns the name of a page into its address, for steps like
     * 'When I am on the "local_aiusageguard > Report" page logged in as "manager1"'.
     *
     * Recognised page names are:
     * | Report | The monthly report |
     *
     * @param string $page The name of the page.
     * @return moodle_url
     */
    protected function resolve_page_url(string $page): moodle_url {
        switch (strtolower($page)) {
            case 'report':
                return new moodle_url('/local/aiusageguard/index.php');
            default:
                throw new Exception('Unrecognised AI Usage Guard page "' . $page . '".');
        }
    }
}
