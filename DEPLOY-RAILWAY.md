# Demo pública en Railway

Una sola imagen de Docker sirve el front (React) y la API (Laravel) en el
mismo dominio. La base se siembra sola con datos ficticios y se reinicia
todas las noches a las 04:00 (hora de México).

## Cuentas de la demo

Aparecen como botones en la pantalla de inicio de sesión. La contraseña de
las tres es `demo1234`.

| Rol | Correo |
| --- | --- |
| Administrador | admin.demo@abarroteskaty.test |
| Cajero | cajero.demo@abarroteskaty.test |
| Almacenista | almacen.demo@abarroteskaty.test |

## Pasos (una sola vez)

1. Entra a <https://railway.com> con tu cuenta de GitHub.
2. **New Project → Deploy from GitHub repo** y elige `grocery_store_v2`.
   En *Settings → Source* selecciona la rama que quieras publicar
   (`diseno-skills` o `main` si ya la uniste).
3. En el mismo proyecto: **+ New → Database → MySQL**.
4. En el servicio de la app, **Settings → Networking → Generate Domain**.
   Copia el dominio (por ejemplo `abarrotes-demo.up.railway.app`).
5. En el servicio de la app, **Variables → Raw Editor** y pega esto,
   cambiando `TU-DOMINIO` y las dos claves:

   ```env
   APP_NAME="Abarrotes Katy"
   APP_KEY=base64:PEGA_AQUI_LA_CLAVE
   APP_URL=https://TU-DOMINIO
   DEMO_MODE=true

   DB_CONNECTION=mysql
   DB_HOST=${{MySQL.MYSQLHOST}}
   DB_PORT=${{MySQL.MYSQLPORT}}
   DB_DATABASE=${{MySQL.MYSQLDATABASE}}
   DB_USERNAME=${{MySQL.MYSQLUSER}}
   DB_PASSWORD=${{MySQL.MYSQLPASSWORD}}

   SESSION_DRIVER=database
   SESSION_SECURE_COOKIE=true
   SANCTUM_STATEFUL_DOMAINS=TU-DOMINIO
   FRONTEND_URL=https://TU-DOMINIO
   CACHE_STORE=database
   QUEUE_CONNECTION=sync
   MAIL_MAILER=log

   GROQ_API_KEY=PEGA_AQUI_TU_CLAVE_DE_GROQ
   ```

   - `APP_KEY`: genérala en tu computadora con
     `php artisan key:generate --show` y pega el resultado completo.
   - `GROQ_API_KEY`: la de <https://console.groq.com/keys> (plan gratuito).
   - No pongas `OLLAMA_URL` (en Railway no hay GPU) ni la clave de FreeOCR.

6. Railway vuelve a desplegar solo. El primer arranque crea las tablas y
   siembra la demo (1–2 minutos). Abre `https://TU-DOMINIO`.

## Cómo funciona la lectura de tickets en la demo

- **Probar con ticket de ejemplo**: usa una lectura real ya guardada de un
  ticket de Coca-Cola (sin datos personales). Es instantánea y no gasta
  ninguna cuota.
- **Foto propia**: se lee con Groq (plan gratuito, ~1 ticket por minuto).
  Cada usuario puede pedir como máximo 6 lecturas por minuto.
- En tu computadora, con Ollama y GLM-OCR encendidos, la lectura es local y
  sin límite (variable `OLLAMA_URL=http://localhost:11434`).

## Mantenimiento

- Reiniciar la demo a mano: en Railway, servicio de la app →
  **⋯ → Run command** → `php artisan demo:reset`.
- Cada `git push` a la rama elegida vuelve a desplegar.
- Costo: Railway da crédito de prueba; después el plan Hobby cuesta unos
  5 USD al mes (app + MySQL pequeños entran en ese monto).

## Probar la imagen en local (opcional)

```bash
docker network create demo-net
docker run -d --name demo-mysql --network demo-net \
  -e MYSQL_ROOT_PASSWORD=demo -e MYSQL_DATABASE=abarrotes mysql:8.4
docker build -t abarrotes-demo .
docker run --rm --network demo-net -p 8080:8080 \
  -e APP_KEY=base64:... -e DEMO_MODE=true -e APP_URL=http://localhost:8080 \
  -e DB_CONNECTION=mysql -e DB_HOST=demo-mysql -e DB_DATABASE=abarrotes \
  -e DB_USERNAME=root -e DB_PASSWORD=demo \
  -e SESSION_DRIVER=database -e SANCTUM_STATEFUL_DOMAINS=localhost:8080 \
  abarrotes-demo
```

## Cuentas propias por rol

Para tener una cuenta de cada rol además de las de demostración, agrega en
*Variables* del servicio `CUENTAS_PASSWORD` (mínimo 10 caracteres). Al arrancar
se crean, y también después del reinicio nocturno:

| Rol | Correo |
|---|---|
| Administrador | admin@abarroteskaty.test |
| Cajero | cajero@abarroteskaty.test |
| Almacenista | almacen@abarroteskaty.test |
