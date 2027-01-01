<?php /** Butuh $page, $pages, $query (filter aktif), $self. */ if ($pages > 1): ?>
<nav class="card-footer d-flex justify-content-between align-items-center" aria-label="Pagination">
  <a class="btn btn-sm btn-outline-secondary<?= $page <= 1 ? ' disabled' : '' ?>" href="<?= e($self . '?' . http_build_query($query + ['page' => $page - 1])) ?>">Previous</a>
  <span class="text-secondary">Page <?= $page ?> of <?= $pages ?></span>
  <a class="btn btn-sm btn-outline-secondary<?= $page >= $pages ? ' disabled' : '' ?>" href="<?= e($self . '?' . http_build_query($query + ['page' => $page + 1])) ?>">Next</a>
</nav>
<?php endif; ?>
