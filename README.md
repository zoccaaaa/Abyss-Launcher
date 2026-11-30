# Abyss-Launcher

## Banco de dados

`database.sql` contém o esquema e uma migração idempotente para as tabelas de pedidos, itens, pagamentos, keys, notificações e histórico.

- Instalação nova: execute o arquivo inteiro no MySQL.
- Banco existente: faça backup e execute o mesmo arquivo; ele preserva os pedidos antigos e os marca como pagos, pois o fluxo anterior os confirmava imediatamente.
- A conexão local usa `localhost` e `root`/`root` como padrão. Em outros ambientes, configure `ABYSS_DB_HOST`, `ABYSS_DB_NAME`, `ABYSS_DB_USER`, `ABYSS_DB_PASSWORD` e, se necessário, `ABYSS_DB_PORT`.

O fluxo novo usa PDO e requer que `pdo_mysql` esteja habilitado no PHP. No `php.ini` ativo pelo Apache, habilite a linha `extension=pdo_mysql` e reinicie o servidor. Confirme com `php -r "print_r(PDO::getAvailableDrivers());"`; a lista deve conter `mysql`.

## Pagamentos demonstrativos

Pedidos iniciados no checkout ficam pendentes e reservam o estoque. O QR visual e o código PIX exibidos são apenas demonstrações internas de R$ 0,01: não há chave recebedora, eles não iniciam uma transferência e não confirmam pagamentos. Somente um administrador autenticado pode aprovar ou recusar o pedido no painel.

Um administrador pode cadastrar keys reais no painel, uma por linha. Para a demonstração acadêmica, no primeiro pedido digital o sistema completa o estoque online configurado com keys `ABYSS-DEMO` fictícias quando faltarem keys cadastradas; elas não ativam jogos reais. Keys reais são reservadas antes das demonstrativas. Enquanto o pedido aguarda aprovação, a key fica apenas reservada ao pedido e não aparece na biblioteca nem pode ser consultada. A aprovação vincula as keys ao cliente e libera cada chave na biblioteca. Recusas restauram o estoque e devolvem as keys reservadas.

## Biblioteca, compras e notificações

A biblioteca e o histórico leem os pedidos do banco e são limitados ao usuário autenticado. As keys ficam ocultas até o cliente pedir para revelá-las e só podem ser consultadas pelo proprietário de um pedido aprovado. Clientes e administradores recebem notificações dentro da conta; o painel permite enviar avisos de promoções para os clientes ativos.
