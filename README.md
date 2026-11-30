# Abyss-Launcher

## Banco de dados

O esquema completo e atualizado fica em `database.sql`. Use esse único arquivo ao criar o banco `projetofinal` em uma instalação nova.

A conexão local usa `localhost` e `root`/`root` como padrão. Em outros ambientes, configure `ABYSS_DB_HOST`, `ABYSS_DB_NAME`, `ABYSS_DB_USER` e `ABYSS_DB_PASSWORD` no servidor PHP.

# Biblioteca

Tela "Minha Biblioteca" do Abyss. Mostra um quadrado para cada jogo comprado e o total de jogos no topo.

- As compras são gravadas em `data/biblioteca.json` pelo projeto **jogo** (botões "Comprar físico/digital").
- `config.php` guarda os endereços dos outros projetos (`home` e `jogo`). Ajuste se as pastas tiverem outro nome.
- A pasta `data/` precisa de permissão de escrita no servidor.
