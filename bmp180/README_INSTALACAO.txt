Projeto BMP180 simulado por potenciômetro — pressão em Pa

Lógica implementada:
- Entrada analógica: GPIO 34.
- Conversão elétrica: 0 a 3,3 V.
- Conversão física simulada: 30000 a 110000 Pa.
- Limite de decisão: 100000 Pa.
- LED vermelho GPIO 5 liga se pressão < 100000 Pa.
- LED verde GPIO 4 liga se pressão >= 100000 Pa.
- Dashboard sem tela de login.
- Gráfico único com eixo Y em Pa, de 30000 a 110000 Pa.

Arquivos principais:
- dashboard.php: painel sem login e gráfico de pressão em Pa.
- api/device.php: recebe JSON do ESP32, grava no banco e retorna histórico.
- firmware/esp32_bmp180_simulado_pot_gpio34_leds.ino: código do ESP32.
- sql/setup_bmp180_pressao_simulada.sql: recria as tabelas IoT do zero.
- sql/alter_bmp180_pressao_simulada.sql: adapta banco existente sem apagar dados.

Instalação recomendada:
1. Fazer backup do projeto atual:
   sudo cp -r /var/www/html/chaves /var/www/html/chaves_backup

2. Copiar os arquivos deste pacote para:
   /var/www/html/chaves/

3. Se estiver mantendo o banco atual, execute:
   mysql -u SEU_USUARIO -p projeto_chaves < /var/www/html/chaves/sql/alter_bmp180_pressao_simulada.sql

4. Se puder recriar as tabelas IoT do zero, execute:
   mysql -u SEU_USUARIO -p < /var/www/html/chaves/sql/setup_bmp180_pressao_simulada.sql

5. Ajustar permissões:
   sudo chown -R www-data:www-data /var/www/html/chaves
   sudo chmod -R 755 /var/www/html/chaves

6. Reiniciar Apache:
   sudo systemctl restart apache2

Teste da API:
http://56.124.102.67/chaves/api/device.php?device_id=esp32-01

A resposta deve conter pressure_pa, pressure_hpa, led_red, led_green e history.
