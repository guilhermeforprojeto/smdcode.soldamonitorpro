<?php
// Copie para config.php no servidor (não vai para o git) e troque o token.
return [
    // Token para /api/relatorio.php (mín. 24 caracteres). Gere com: php -r "echo bin2hex(random_bytes(24));"
    'admin_token' => 'TROQUE-ESTE-TOKEN',
    // Opcional: pasta fora do public_html para o SQLite, ex.: '/home/USUARIO/smdcode-data'
    // 'data_dir' => '/home/USUARIO/smdcode-data',
];
