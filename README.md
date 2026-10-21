# Учет сертификатов и заявок на сертификаты

Ведение клиентской базы, а также доставки молочной продукции с фермы.

## Содержание

- [Описание](#описание)
- [Установка](#установка)
- [Установка Nginx](#установка Nginx)
- [Настройка](#настройка)
- [Использование](#использование)

## Описание

WEB-приложение предназначено для учета сертификатов и заявок на сертификаты.

Позволяет:
- отображать статистику по сертификатам и заявкам по ним


## Установка

Шаги по установке проекта:

1. Клонируйте репозиторий:

   Скачайте архив с актуальным релизом и разархивируйте его

2. Добавить текущего пользователя в группу docker

   sudo usermod -aG docker $USER

3. Применить изменения группы

   Выйти и заново войти в систему

   logout

4. Запустить через docker:
    1) если через Laravel Sail:

   docker run --rm \
   -u "$(id -u):$(id -g)" \
   -v "$(pwd):/var/www/html" \
   -w /var/www/html \
   laravelsail/php84-composer:latest \
   composer install --ignore-platform-reqs

    2) если через docker-compose
       
   docker run --rm \
   -u "$(id -u):$(id -g)" \
   -v "$(pwd):/var/www/html" \
   -w /var/www/html \
   composer:latest \
   composer install --ignore-platform-reqs



5. Скопировать .env.example файл как .env и отредактировать его с учетом актуальных настроек
6. Перейти в директорию приложения и запустить контейнеры
    1) через Laravel Sail
   
   ./vendor/bin/sail up -d

    2) если через docker-compose

   docker-compose up -d

7. Подключится в контейнер:   
    1) через Laravel Sail

   ./vendor/bin/sail bash

    2) если через docker-compose

   docker-compose exec    

9. создать символическую ссылку на директорию с вложениями
   php artisan storage:link

10. создать ключ для проекта

    php artisan key:generate


## Установка Nginx

Пошаговая инструкция по настройке Nginx на новом сервере для доступа к сайту через интернет

Ниже представлена инструкция по развёртыванию Nginx на новом сервере (Ubuntu 24.04) для доступа к сайту из интернета. Инструкция основана на практическом опыте и описывает настройку хост-Nginx как единой точки входа (reverse proxy) для сайтов, работающих в Docker-контейнерах.
📋 Шаг 0: Предварительные требования

Перед началом убедитесь, что у вас есть:

    Новый сервер с Ubuntu 24.04.

    Доступ по SSH с правами sudo.

    Доменное имя, A-запись которого указывает на публичный IP-адрес сервера.

    Docker и Docker Compose, установленные на сервере.

🌐 Шаг 1: Создание статической Docker-сети

Чтобы IP-адреса контейнеров не менялись после перезагрузки, создайте пользовательскую сеть с фиксированной подсетью.
bash

# Создаём сеть с подсетью 172.20.0.0/16
docker network create --subnet=172.20.0.0/16 --driver bridge static_web_network

Проверка:
bash

docker network ls | grep static_web_network

⚙️ Шаг 2: Настройка docker-compose.yml для использования статической сети

В файле docker-compose.yml вашего проекта укажите, что контейнеры должны использовать созданную сеть и иметь статические IP-адреса.

Пример для сервиса nginx (контейнер с сайтом):
yaml

services:
  nginx:
    image: nginx:alpine
    container_name: certificate-nginx
    ports:
      - "8081:80"  # Проброс порта для отладки (можно закрыть после настройки)
    volumes:
      - ./:/var/www/html
      - ./docker/nginx/default.conf:/etc/nginx/conf.d/default.conf
    networks:
      static_web_network:
        ipv4_address: 172.20.0.11  # Статический IP для контейнера
    restart: unless-stopped

networks:
  static_web_network:
    external: true  # Сеть уже создана вручную

Важно: Аналогично задайте статические IP для всех сервисов (php, pgsql и т.д.), чтобы они были предсказуемы.
🛠️ Шаг 3: Установка и настройка хост-Nginx

    Установите Nginx:
    bash

    sudo apt update
    sudo apt install nginx -y

    Создайте конфигурационный файл для вашего сайта:
    bash

    sudo nano /etc/nginx/sites-available/applications.conf

    Вставьте следующую конфигурацию (замените домен и IP контейнера на свои):
    nginx

    server {
        listen 80;
        server_name st.tppinfo.ru;  # Ваш домен

        location / {
            # Указываем статический IP контейнера с сайтом
            proxy_pass http://172.20.0.11:80;

            # Передаём заголовки для корректной работы приложения
            proxy_set_header Host $host;
            proxy_set_header X-Real-IP $remote_addr;
            proxy_set_header X-Forwarded-For $proxy_add_x_forwarded_for;
            proxy_set_header X-Forwarded-Proto $scheme;
            proxy_set_header X-Forwarded-Host $server_name;
            proxy_set_header X-Forwarded-Port $server_port;

            # Увеличиваем лимит размера загружаемых файлов
            client_max_body_size 50M;  # Например, 50 МБ
        }
    }

    Активируйте конфигурацию:
    bash

    sudo ln -s /etc/nginx/sites-available/applications.conf /etc/nginx/sites-enabled/
    sudo rm /etc/nginx/sites-enabled/default  # Удалите дефолтный сайт, если он мешает

    Проверьте и перезагрузите Nginx:
    bash

    sudo nginx -t && sudo systemctl reload nginx

🔒 Шаг 4: Настройка HTTPS с помощью Let's Encrypt (Certbot)

    Установите Certbot и плагин для Nginx:
    bash

    sudo apt install certbot python3-certbot-nginx -y

    Получите SSL-сертификат:
    bash

    sudo certbot --nginx -d st.tppinfo.ru

    Certbot автоматически настроит HTTPS и добавит блок server для порта 443.

    Проверьте автоматическое обновление:
    bash

    sudo certbot renew --dry-run

🔐 Шаг 5: Настройка аутентификации PAM (опционально)

Если требуется ограничить доступ к сайту по системным учётным записям:

    Установите модуль PAM:
    bash

    sudo apt install libnginx-mod-http-auth-pam -y

    Создайте файл со списком разрешённых пользователей:
    bash

    sudo nano /etc/nginx/restricted_users

    Добавьте имена пользователей, например:
    text

    alex
    maria

    bash

    sudo chown root:www-data /etc/nginx/restricted_users
    sudo chmod 640 /etc/nginx/restricted_users

    Настройте сервис PAM:
    bash

    sudo nano /etc/pam.d/nginx

    Содержимое:
    pam

    auth required pam_listfile.so onerr=fail item=user sense=allow file=/etc/nginx/restricted_users
    auth include common-auth
    account include common-account

        Для работы PAM пользователь www-data должен быть в группе shadow.

    Добавьте директивы auth_pam в конфигурацию Nginx:

        Важно: Добавьте их в блок server для порта 443 (HTTPS), так как редирект с HTTP происходит до проверки аутентификации.

    nginx

    server {
        listen 443 ssl;
        server_name st.tppinfo.ru;
        # ... SSL-сертификаты ...

        location / {
            auth_pam "Secure Zone";
            auth_pam_service_name "nginx";

            proxy_pass http://172.20.0.11:80;
            # ... остальные заголовки ...
        }
    }

    Перезагрузите Nginx:
    bash

    sudo nginx -t && sudo systemctl restart nginx

✅ Шаг 6: Проверка работы и диагностика

    Проверьте доступность сайта извне:
    bash

    curl -I http://st.tppinfo.ru
    # Должен быть ответ 200 OK или 301/302 (редирект на HTTPS)

    Проверьте HTTPS и аутентификацию (если настроена):
    bash

    curl -k -I https://st.tppinfo.ru
    # Если включена PAM-авторизация, должен быть заголовок WWW-Authenticate

    Посмотрите логи при ошибках:
    bash

    sudo tail -f /var/log/nginx/error.log



## Настройка

1. Ограничения размеров загружаемых на сайт файлов
   
    **Шаг 1: Увеличиваем client_max_body_size в хост-Nginx**

    _sudo nano /etc/nginx/nginx.conf_

    Добавьте в секцию http {:

    _http {
    # Увеличиваем максимальный размер загружаемых файлов
    client_max_body_size 50M;  # Задайте нужный вам размер
    
        # Остальные настройки...
    }_

    **Шаг 2: Проверяем и перезагружаем Nginx**

    _# Проверяем синтаксис
    sudo nginx -t

    # Перезагружаем Nginx
    sudo systemctl reload nginx_

    **Шаг 3: Проверяем настройки контейнерного Nginx**

    Для Laravel также нужно проверить конфигурацию Nginx в контейнере:

    _cd ~/certificate-app
    nano docker/nginx/default.conf_

    Добавьте в секцию server {:

    _server {
    listen 80;
    server_name localhost;

    # Увеличиваем лимит для контейнерного Nginx
    client_max_body_size 50M;
    
    # Остальные настройки...
    }_

    # Перезапускаем контейнерный Nginx
    _docker-compose restart nginx_

    **Шаг 4: Проверяем настройки PHP**

    Также нужно убедиться, что PHP настроен на прием больших файлов:

    # Проверяем текущие настройки PHP
    _docker exec certificate-php php -i | grep -E "upload_max_filesize|post_max_size"_

    Если нужно увеличить, отредактируйте php.ini:

    _nano docker/php/php.ini_

    _upload_max_filesize = 50M
    post_max_size = 55M  # Должен быть больше upload_max_filesize
    memory_limit = 256M
    max_execution_time = 300_

    # Пересобираем образ PHP
    _docker-compose build php
    docker-compose up -d_


## Использование

WEB-приложение предназначено для 


