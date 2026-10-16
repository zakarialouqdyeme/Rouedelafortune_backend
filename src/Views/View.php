<?php

namespace App\Views;

final class View
{
    public static function render(string $view, array $data = [], bool $layout = true): void
    {
        extract($data, EXTR_SKIP);
        ob_start();
        require BASE_PATH . '/src/Views/' . $view . '.php';
        $content = ob_get_clean();
        if ($layout) {
            require BASE_PATH . '/src/Views/admin/layout.php';
        } else {
            echo $content;
        }
    }
}
