<?php

/*
 * Front controller da raiz, para a Hostinger (deploy pelo Git na subpasta
 * public_html/emissor_nota_fiscal, sem poder apontar o domínio para public/).
 *
 * Ele só repassa para o public/index.php. Precisa estar aqui (e não só em
 * public/) porque o Laravel descobre a subpasta pelo caminho do script:
 * com o script em /emissor_nota_fiscal/index.php, as URLs geradas saem com
 * /emissor_nota_fiscal. O .htaccess desta pasta entrega os arquivos de public/.
 *
 * No ambiente local (Docker/nginx apontando para public/) este arquivo não é usado.
 */

require __DIR__.'/public/index.php';
