<?php
declare(strict_types=1);

function trunk_paginate(int $totalRows, int $page, int $perPage = 20): array
{
    $perPage = max(1, min(100, $perPage));
    $totalRows = max(0, $totalRows);
    $totalPages = max(1, (int) ceil($totalRows / $perPage));
    $page = max(1, min($totalPages, $page));
    $offset = ($page - 1) * $perPage;

    return [
        'page'        => $page,
        'per_page'    => $perPage,
        'total'       => $totalRows,
        'total_pages' => $totalPages,
        'offset'      => $offset,
    ];
}

function trunk_render_pagination(array $pg, string $paramName = 'page', array $extraQuery = []): string
{
    $total = (int) ($pg['total'] ?? 0);
    $page = (int) ($pg['page'] ?? 1);
    $perPage = (int) ($pg['per_page'] ?? 20);
    $totalPages = (int) ($pg['total_pages'] ?? 1);

    if ($total <= 0) {
        return '';
    }

    $from = (($page - 1) * $perPage) + 1;
    $to = min($total, $page * $perPage);

    $buildUrl = static function (int $targetPage) use ($paramName, $extraQuery): string {
        $q = array_merge($_GET, $extraQuery, [$paramName => $targetPage]);
        return '?' . http_build_query($q);
    };

    $html = '<div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mt-3 px-1">';
    $html .= '<div class="small text-muted">Showing <strong>' . $from . '–' . $to . '</strong> of <strong>' . $total . '</strong></div>';

    if ($totalPages > 1) {
        $html .= '<nav aria-label="Pagination"><ul class="pagination pagination-sm mb-0">';
        $prevDisabled = $page <= 1 ? ' disabled' : '';
        $html .= '<li class="page-item' . $prevDisabled . '"><a class="page-link" href="' . htmlspecialchars($buildUrl(max(1, $page - 1)), ENT_QUOTES, 'UTF-8') . '">&laquo; Prev</a></li>';

        $start = max(1, $page - 2);
        $end = min($totalPages, $page + 2);
        if ($start > 1) {
            $html .= '<li class="page-item"><a class="page-link" href="' . htmlspecialchars($buildUrl(1), ENT_QUOTES, 'UTF-8') . '">1</a></li>';
            if ($start > 2) {
                $html .= '<li class="page-item disabled"><span class="page-link">&hellip;</span></li>';
            }
        }
        for ($i = $start; $i <= $end; $i++) {
            $active = $i === $page ? ' active' : '';
            $html .= '<li class="page-item' . $active . '"><a class="page-link" href="' . htmlspecialchars($buildUrl($i), ENT_QUOTES, 'UTF-8') . '">' . $i . '</a></li>';
        }
        if ($end < $totalPages) {
            if ($end < $totalPages - 1) {
                $html .= '<li class="page-item disabled"><span class="page-link">&hellip;</span></li>';
            }
            $html .= '<li class="page-item"><a class="page-link" href="' . htmlspecialchars($buildUrl($totalPages), ENT_QUOTES, 'UTF-8') . '">' . $totalPages . '</a></li>';
        }

        $nextDisabled = $page >= $totalPages ? ' disabled' : '';
        $html .= '<li class="page-item' . $nextDisabled . '"><a class="page-link" href="' . htmlspecialchars($buildUrl(min($totalPages, $page + 1)), ENT_QUOTES, 'UTF-8') . '">Next &raquo;</a></li>';
        $html .= '</ul></nav>';
    }

    $html .= '</div>';
    return $html;
}
