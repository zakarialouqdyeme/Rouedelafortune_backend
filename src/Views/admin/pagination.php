<?php $pages=$p->pages($total); if($pages>1): ?>
<nav aria-label="Pagination"><ul class="pagination justify-content-end">
<li class="page-item <?= $p->page<=1?'disabled':'' ?>"><a class="page-link" href="<?= e($p->query($p->page-1)) ?>">Précédent</a></li>
<li class="page-item disabled"><span class="page-link">Page <?= $p->page ?> / <?= $pages ?></span></li>
<li class="page-item <?= $p->page>=$pages?'disabled':'' ?>"><a class="page-link" href="<?= e($p->query($p->page+1)) ?>">Suivant</a></li>
</ul></nav><?php endif; ?>
