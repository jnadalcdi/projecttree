<?php

/**
 * -------------------------------------------------------------------------
 * Project Tree plugin for GLPI
 * -------------------------------------------------------------------------
 *
 * MIT License
 *
 * Permission is hereby granted, free of charge, to any person obtaining a copy
 * of this software and associated documentation files (the "Software"), to deal
 * in the Software without restriction, including without limitation the rights
 * to use, copy, modify, merge, publish, distribute, sublicense, and/or sell
 * copies of the Software, and to permit persons to whom the Software is
 * furnished to do so, subject to the following conditions:
 *
 * The above copyright notice and this permission notice shall be included in all
 * copies or substantial portions of the Software.
 *
 * THE SOFTWARE IS PROVIDED "AS IS", WITHOUT WARRANTY OF ANY KIND, EXPRESS OR
 * IMPLIED, INCLUDING BUT NOT LIMITED TO THE WARRANTIES OF MERCHANTABILITY,
 * FITNESS FOR A PARTICULAR PURPOSE AND NONINFRINGEMENT. IN NO EVENT SHALL THE
 * AUTHORS OR COPYRIGHT HOLDERS BE LIABLE FOR ANY CLAIM, DAMAGES OR OTHER
 * LIABILITY, WHETHER IN AN ACTION OF CONTRACT, TORT OR OTHERWISE, ARISING FROM,
 * OUT OF OR IN CONNECTION WITH THE SOFTWARE OR THE USE OR OTHER DEALINGS IN THE
 * SOFTWARE.
 * -------------------------------------------------------------------------
 * @copyright Copyright (C) 2026 by the Project Tree plugin team.
 * @license   MIT https://opensource.org/licenses/mit-license.php
 * @link      https://github.com/jnadalcdi/projecttree
 * -------------------------------------------------------------------------
 */

namespace GlpiPlugin\Projecttree;

use GLPIPDF;

/**
 * GLPI's PDF engine (TCPDF) with a way to forget the header of the last
 * table. TCPDF keeps a table header (<thead>) to repeat it on the next
 * pages; after a block written again on a new page (transaction rolled
 * back) or at the end of a block, it would otherwise be printed again on
 * top of the next page.
 */
final class TreePdf extends GLPIPDF
{
    /** Last page where the table header was printed */
    private int $headed_page = 0;

    public function forgetTableHeader(): void
    {
        $this->thead        = '';
        $this->theadMargins = [];
    }

    /**
     * A project with its whole branch, kept on one page: when it does not fit
     * in what is left, it starts the next one. A branch longer than a page is
     * written as the project, then each subproject with its own branch, kept
     * whole the same way. Each page starts with the table header.
     *
     * @param list<array{depth: int, html: string}> $items table rows, the project first
     * @param string $head opening of a table with its header, up to <tbody>
     * @param string $open opening of a table without header, up to <tbody>
     */
    public function writeBranch(array $items, string $head, string $open): void
    {
        $with_head = $this->getPage() !== $this->headed_page;
        $html      = self::table($items, $with_head ? $head : $open);
        if (count($items) === 1 || $this->fits($html, false)) {
            $this->writeTable($html, $with_head);
            return;
        }

        $html = self::table($items, $head);
        if ($this->fits($html, true)) {
            $this->AddPage();
            $this->writeTable($html, true);
            return;
        }

        $this->writeBranch([$items[0]], $head, $open);
        $depth = $items[0]['depth'] + 1;
        $child = [];
        foreach (array_slice($items, 1) as $item) {
            if ($item['depth'] === $depth && $child !== []) {
                $this->writeBranch($child, $head, $open);
                $child = [];
            }
            $child[] = $item;
        }
        if ($child !== []) {
            $this->writeBranch($child, $head, $open);
        }
    }

    /**
     * @param list<array{depth: int, html: string}> $items
     */
    private static function table(array $items, string $open): string
    {
        return $open . implode('', array_column($items, 'html')) . '</tbody></table>';
    }

    private function writeTable(string $html, bool $with_head): void
    {
        $page = $this->getPage();
        $this->writeHTML($html, false, false, true);
        $this->forgetTableHeader();
        if ($with_head) {
            $this->headed_page = $page;
        }
    }

    /**
     * Whether some HTML fits in what is left of the page (or on a new page),
     * measured by writing it on a throwaway copy. TCPDF transactions are not
     * used: writeHTML() opens its own (table headers), which commits an outer
     * one and leaves its rollback doing nothing.
     */
    private function fits(string $html, bool $new_page): bool
    {
        $probe = clone $this;
        if ($new_page) {
            $probe->AddPage();
        }
        $page = $probe->getPage();
        $probe->writeHTML($html, false, false, true);
        $fits = $probe->getPage() === $page;
        // Same cleanup as TCPDF's commitTransaction(): keep the shared cache files
        $probe->_destroy(true, true);
        $probe->file_id = null;

        return $fits;
    }
}
