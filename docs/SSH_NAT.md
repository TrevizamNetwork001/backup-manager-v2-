# SSH Pull quando o servidor de backup usa NAT

Este procedimento vale quando o Backup Manager inicia uma conexão SSH com um equipamento e há um roteador fazendo NAT entre eles. Ele também ajuda quando o teste a partir de uma rede externa funciona, mas o teste a partir do servidor de backup falha com `SSH_TIMEOUT`.

**Todos os endereços e nomes desta página são fictícios.** `192.0.2.0/24` e `198.51.100.0/24` são faixas reservadas para documentação. Substitua os valores pelos do seu ambiente antes de executar os comandos.

No exemplo, o servidor de backup é `10.0.0.10`, o equipamento SSH é `192.0.2.6:4822` e o roteador intermediário troca a origem por `198.51.100.1`:

```text
Backup Manager 10.0.0.10 → roteador NAT → 198.51.100.1 → equipamento 192.0.2.6:4822
```

A ACL SSH do equipamento avalia a **origem que chega a ele**, após o NAT. Liberar `10.0.0.10` na ACL não libera uma conexão que chega como `198.51.100.1`. A ACL de origens do **FTP no painel** é separada e não controla o SSH de saída do Backup Manager.

## Localizar onde a conexão para

1. Confira no painel o IP de gerenciamento e a porta da credencial SSH. O teste de credencial verifica conexão, autenticação e prompt; `SSH_TIMEOUT` sozinho não identifica em qual etapa houve demora.
2. No host do Backup Manager, teste a porta e consulte a rota:

   ```bash
   ip route get 192.0.2.6
   nc -vz -w 5 192.0.2.6 4822
   ```

3. Se o host conectar e o painel não, teste a partir do contêiner `app`, no diretório do projeto:

   ```bash
   cd /opt/backup-manager-v2
   docker compose exec -T app php -r '$e=0; $m=""; $s=@fsockopen("192.0.2.6",4822,$e,$m,5); echo $s ? "TCP OK\n" : "TCP FALHOU: $e $m\n"; if ($s) fclose($s);'
   ```

4. Se o host também der timeout, observe uma tentativa no roteador intermediário. Em MikroTik RouterOS, use a sintaxe do modo `quick` **sem** o prefixo `filter-`:

   ```text
   /tool sniffer quick ip-address=192.0.2.6/32 port=4822
   ```

   Em outro terminal, repita o `nc` no servidor; pare a captura com `Ctrl+C`. Compare a origem na interface de entrada e na interface de saída. Se houver SYN na saída com origem traduzida e nenhum pacote de resposta, confira a ACL e a rota de retorno no equipamento. Se o pacote não sair do roteador, confira suas regras de roteamento e firewall. Uma captura vazia também pode depender de aceleração de tráfego; confirme com os contadores das regras.

5. No Huawei VRP, confira a porta, a ACL vinculada ao SSH, os contadores das regras e a rota de volta ao IP privado do servidor:

   ```text
   display ssh server status
   display acl 2001
   display ip routing-table 10.0.0.10
   ```

   `2001` é apenas um número de exemplo. Compare os contadores antes e depois de **uma nova tentativa**; valores acumulados isolados não identificam a conexão. Uma regra para `10.0.0.10` com zero acessos é esperada se o roteador estiver enviando o tráfego como `198.51.100.1`.

## Corrigir sem ampliar a ACL SSH

Se o equipamento tem rota de retorno para `10.0.0.10`, preserve esse IP somente na conexão para `192.0.2.6:4822`. No MikroTik, crie uma exceção `srcnat action=accept` **antes** da regra que faz masquerade. Os comandos abaixo criam a regra desativada, configuram todos os campos e só então a habilitam. Digite cada linha separadamente:

```text
/ip firewall nat print where comment=BM-SSH-EXEMPLO
/ip firewall nat add chain=srcnat action=accept disabled=yes place-before=0 comment=BM-SSH-EXEMPLO
/ip firewall nat set [find comment=BM-SSH-EXEMPLO] src-address=10.0.0.10
/ip firewall nat set [find comment=BM-SSH-EXEMPLO] dst-address=192.0.2.6 protocol=tcp dst-port=4822
/ip firewall nat print detail where comment=BM-SSH-EXEMPLO
/ip firewall nat enable [find comment=BM-SSH-EXEMPLO]
```

Se a primeira consulta já mostrar uma regra com esse comentário, escolha outro identificador único antes de criar uma nova. Antes de habilitar, confirme origem, destino, protocolo, porta, `chain=srcnat`, `action=accept`, posição anterior ao masquerade e estado desativado. Não use uma exceção de NAT sem origem e destino específicos. Conexões antigas podem conservar a tradução anterior; faça uma nova tentativa TCP.

Se **não houver rota de retorno** ao IP privado, essa exceção sozinha não basta. Ajuste a rota ou use uma tradução de origem dedicada e permita apenas esse endereço na ACL SSH, com restrição de origem no roteador intermediário. Permitir na ACL um IP de NAT compartilhado pode dar acesso SSH a outros clientes que saem pelo mesmo endereço.

## Confirmar

Repita o `nc` no host e o **Testar conexão SSH** no painel. Na captura, a saída do roteador deve manter `10.0.0.10` como origem; a regra correspondente da ACL SSH deve contar a nova tentativa. Depois, execute um backup manual e confirme execução concluída e artefato íntegro. Uma porta TCP aberta confirma apenas a conectividade, não o backup.

Para reverter somente a regra de exemplo no MikroTik, depois de identificar a regra pelo comentário único:

```text
/ip firewall nat disable [find comment=BM-SSH-EXEMPLO]
```
