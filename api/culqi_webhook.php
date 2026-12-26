<?php
declare(strict_types=1);

// No aceptar notificaciones externas como autorización de cobro.
// Las operaciones ambiguas se concilian con una consulta autenticada desde CLI.
http_response_code(404);
