# wp-create-draft

![Views](https://hits.sh/github.com/RasimAghayev/wp-create-draft.svg?label=views&color=0e75b6)


Маленький PHP-скрипт для создания черновиков постов на WordPress через REST API.

## Требования

- PHP 8.1+
- Расширение `curl`

## Установка

```bash
git clone https://github.com/RasimAghayev/wp-create-draft.git
cd wp-create-draft
# или просто скачайте файл wp-create-draft.php
```

## Использование

```bash
php wp-create-draft.php <site_url> <username> <application_password> [title] [content]
```

### Примеры

**Минимальный вызов** (title и content подставятся автоматически):
```bash
php wp-create-draft.php https://example.com admin "xxxx xxxx xxxx xxxx xxxx xxxx"
```

**Со своим заголовком и текстом**:
```bash
php wp-create-draft.php https://example.com admin "xxxx xxxx xxxx xxxx xxxx xxxx" "Мой пост" "Текст поста"
```

## Важно про пароль

WordPress REST API **не принимает обычный пароль от аккаунта** для Basic Auth — такие запросы блокируются самим WordPress. Нужен **Application Password**:

1. Зайдите в админку WordPress под нужным пользователем.
2. **Пользователи → Ваш профиль → Application Passwords** (доступно с WP 5.6+).
3. Создайте новый пароль приложения, скопируйте значение вида `xxxx xxxx xxxx xxxx xxxx xxxx`.
4. Передайте именно это значение третьим аргументом — **не пароль от личного кабинета**.

> Если Application Passwords отключены на сайте (или REST API совсем закрыт), запрос вернёт `401`/`403` — скрипт корректно это отобразит.

## Вывод

### Успех
```
Черновик успешно создан. ID поста: 123
Ссылка на редактирование: https://example.com/wp-admin/post.php?post=123&action=edit
```

### Ошибка (в stderr, код выхода ≠ 0)
```
Ошибка: Неверный логин или пароль (401 Unauthorized). Убедитесь, что используется Application Password, а не обычный пароль от аккаунта.
HTTP-код: 401
Код ошибки WP: rest_forbidden
Сообщение WP: ...
```

## Обрабатываемые ситуации

| Ситуация | Вывод |
|---|---|
| Сайт недоступен / DNS не резолвится | `Не удалось подключиться к сайту...` |
| Таймаут | `Превышено время ожидания...` (10 сек на соединение, 15 сек на запрос) |
| Неверный логин/пароль | `401 Unauthorized` + подсказка про Application Password |
| Недостаточно прав / REST API отключён | `403 Forbidden` |
| Неверный адрес сайта / API не найден | `404 Not Found` |
| Ошибка сервера | `5xx` |

## Архитектура

Скрипт разбит на чистые функции с единой ответственностью:

```
parseArguments()    → парсит и валидирует CLI-аргументы
buildPayload()      → формирует JSON для WP REST API
sendRequest()       → выполняет HTTP POST через cURL
handleNetworkError()→ обрабатывает сетевые ошибки (timeout, DNS и т.д.)
handleApiError()    → обрабатывает ошибки API (401, 403, 404, 5xx)
handleSuccess()     → выводит ID созданного поста
fail()              → единая точка вывода ошибок в stderr
```

**Принципы:**
- **DRY** — `fail()` единая точка вывода всех ошибок
- **KISS** — никаких зависимостей, только `curl`
- **YAGNI** — нет конфиг-файлов, env-переменных, DI-контейнеров
- **Single Responsibility** — каждая функция делает ровно одно дело

## Лицензия

MIT
