<?php
/** Registro delle azioni: accessi, pubblicazioni, modifiche a prezzi e utenti. Solo Amministratore. */
declare(strict_types=1);

require dirname(__DIR__) . '/app/admin.php';

require_role('admin');

require_once CM_APP . '/audit.php';
if (is_provider()) {
    redirect('../superadmin/registro.php?fonte=console');      // per il fornitore il registro è uno solo
}

admin_header('Registro *azioni*', 'registro.php', ['lead' => 'Accessi, pubblicazioni, utenti e impostazioni della console.']);
echo '<section class="card">' . audit_table_html('registro.php?', 'registro.php') . '</section>';
admin_footer();
