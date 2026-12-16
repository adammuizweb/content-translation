<?php
declare(strict_types=1);

return static function (PDO $pdo): void {
    $pdo->exec("ALTER TABLE post_translations
        MODIFY created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
        MODIFY updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP");
};
