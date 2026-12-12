<?php

/**
 * @brief PreCheck, a plugin for Dotclear 2
 *
 * @package Dotclear
 * @subpackage Plugins
 *
 * @author Franck Paul
 *
 * @copyright Franck Paul contact@open-time.net
 * @copyright GPL-2.0 https://www.gnu.org/licenses/gpl-2.0.html
 */

declare(strict_types=1);

namespace Dotclear\Plugin\PreCheck;

use Dotclear\App;
use Dotclear\Helper\File\Files;
use Dotclear\Helper\Html\Form\Component;
use Dotclear\Helper\Html\Form\Details;
use Dotclear\Helper\Html\Form\Div;
use Dotclear\Helper\Html\Form\Note;
use Dotclear\Helper\Html\Form\Single;
use Dotclear\Helper\Html\Form\Summary;
use Dotclear\Helper\Html\Html;
use Dotclear\Helper\Process\TraitProcess;
use Dotclear\Plugin\PreCheck\Version\Version;

class Manage
{
    use TraitProcess;

    private static Div $div;

    private static bool $status;

    /**
     * Initializes the page.
     */
    public static function init(): bool
    {
        return self::status(My::checkContext(My::MANAGE));
    }

    /**
     * Processes the request(s).
     */
    public static function process(): bool
    {
        if (!self::status()) {
            return false;
        }

        self::$div = (new Div('precheck'))
            ->separator((new Single('hr'))->render());

        self::$status = true;
        $results      = [];

        // Run pre checks
        // --------------

        // Get current Dotclear version and found all precheck needed to be done
        $current = App::version()->getVersion();

        // Get list of existing prechecks
        $prechecks = self::getPreCheckVersions();

        // Execute each precheck and add its result to the main result (if their version is higher than current)
        foreach ($prechecks as $precheck) {
            $warning = false;
            require_once $precheck['file'];
            $result = $precheck['class']::check($warning);
            if ($result instanceof Component) {
                // Some actions should be taken before upgrading
                $results[] = (new Details('precheck-' . $precheck['version']))
                    ->open(true)
                    ->summary(
                        // @phpstan-ignore ternary.alwaysFalse ($warning is passed by reference to check() method and may be modified)
                        (new Summary(sprintf($warning
                            ? __('Some checks requested by Dotclear <strong>%1$s</strong> must be performed before upgrading to this version:')
                            : __('Some of the recommended checks for Dotclear <strong>%1$s</strong> will need to be performed with this version:'), $precheck['version'])))
                            // @phpstan-ignore ternary.alwaysFalse ($warning is passed by reference to check() method and may be modified)
                            ->class($warning ? 'precheck_warning' : '')
                    )
                    ->items([
                        $result,
                    ]);
                // Change status to show details in render
                self::$status = false;
            }
        }

        // Add all results to the main Div
        self::$div->items($results);

        return true;
    }

    /**
     * Renders the page.
     */
    public static function render(): void
    {
        if (!self::status()) {
            return;
        }

        App::backend()->page()->openModule(
            My::name(),
            My::cssLoad('backend.css')
        );

        echo App::backend()->page()->breadcrumb(
            [
                Html::escapeHTML(App::blog()->name()) => '',
                __('Pre check')                       => '',
            ]
        );
        echo App::backend()->notices()->getNotices();

        if (self::$status) {
            echo (new Note())
                ->text(__('Everything looks fine; you should be able to perform the update without any problems.'))
                ->render();
        } else {
            // Display result of pre checks if any
            echo self::$div->render();
        }

        App::backend()->page()->closeModule();
    }

    /**
     * Get list of PreCheck to do in the Version subfolder
     *
     * @return  list<array{version: string, file: non-falsy-string, class: class-string<Version>}>
     */
    private static function getPreCheckVersions(): array
    {
        // Prepare upgrades scan
        $path      = 'Version';
        $dir       = implode(DIRECTORY_SEPARATOR, [__DIR__, $path, '']);
        $namespace = implode('\\', [__NAMESPACE__, $path, '']);

        // Scan GrowUp folder to find available upgrades
        $prechecks = [];
        foreach (Files::scandir($dir) as $file) {
            // Need only pre check files
            if (!str_starts_with($file, $path . '_')) {
                continue;
            }

            if (!str_contains($file, '.php')) {
                continue;
            }

            // Remove unwanted file name parts and split it by _
            $parts = explode('_', substr($file, strlen($path) + 1, -4));    // Remove .php extension

            $version = '';
            foreach ($parts as $part) {
                if ($version === '') {
                    $version = $part;
                } else {
                    $version .= (is_numeric($part) ? '.' : '-') . $part;
                }
            }

            // set growup version info
            $file = $dir . $file;
            require_once $file;
            $class = $namespace . substr(basename($file), 0, -4); // Remove .php extension
            if (!is_a($class, Version::class, true)) {
                continue;
            }

            $prechecks[] = [
                'version' => $version,
                'file'    => $file,
                'class'   => $class,
            ];
        }

        // Sort pre check versions
        usort($prechecks, fn (array $a, array $b): int => version_compare($a['version'], $b['version'], '>') ? 1 : -1);

        return $prechecks;
    }
}
