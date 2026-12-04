# Plataforma Kollasuyo

Plataforma web para administrar la información de membresía de las iglesias del Distrito Kollasuyo. El componente móvil consume la API y el motor de Holt estima la variación de la membresía a partir de cortes mensuales comparables.

## Funciones principales

- Administración de usuarios, roles, circuitos e iglesias.
- Registro, validación y consolidación de cortes mensuales de membresía.
- Consulta de miembros, indicadores e información distrital.
- Cliente móvil para registrar cortes y asistencia y consultar circulares.
- Importación de datos históricos con control de procedencia.
- Evaluación temporal y pronóstico de membresía con Holt.

## Protocolo predictivo

Holt lineal sin estacionalidad es el aporte predictivo integrado. Su desempeño no se presupone: se compara con último valor observado, suavizamiento exponencial simple y regresión lineal temporal.

| Elemento | Decisión metodológica |
|---|---|
| Unidad de análisis | Un total mensual distrital agregado de las 24 iglesias |
| Serie mínima | 20 meses continuos y completos, con horizonte acotado por la longitud de la serie |
| Desarrollo con 36 meses | Primeros 30 meses |
| Comprobación final | Últimos 6 meses, reservados |
| Evaluación interna | Siete orígenes expansivos desde 18 hasta 24 meses |
| Horizontes | De 1 a 6 meses |
| Métrica principal | MAE |
| Métrica complementaria | RMSE |

Los datos sintéticos sirven únicamente para probar el funcionamiento. La validación de precisión requiere registros históricos reales. SIGEM no rellena meses faltantes, no convierte totales anuales en observaciones mensuales y no oculta estimaciones negativas.

## Instalar en otro equipo con Windows

Usa Git, Composer 2, PHP 8.3 de línea de comandos, Node.js 22 desde la versión 22.12 o Node.js 24 LTS con npm y Python 3.14 de 64 bits. Para SQLite, habilita `pdo_sqlite` en el PHP que muestra `php --ini`. Para MariaDB, habilita `pdo_mysql` en ese mismo PHP.

### 1. Clonar y preparar la base local

Ejecuta estos comandos en PowerShell.

```powershell
git clone https://github.com/Ronald666fsociety/PROYECTO_SIGEM.git
Set-Location PROYECTO_SIGEM
Copy-Item .env.example .env

if (-not (Test-Path .\database\kollasuyo-v2.sqlite)) {
    New-Item -ItemType File -Path .\database\kollasuyo-v2.sqlite
}
(Resolve-Path .\database\kollasuyo-v2.sqlite).Path.Replace('\', '/')
```

Abre `.env` y configura la ruta absoluta que imprimió PowerShell. Define el correo y una contraseña nueva para el administrador local antes de inicializar la base.

```dotenv
APP_URL=http://127.0.0.1:8000
DB_CONNECTION=sqlite
DB_DATABASE="C:/ruta/PROYECTO_SIGEM/database/kollasuyo-v2.sqlite"
SIGEM_ADMIN_EMAIL=admin@kollasuyo.local
SIGEM_ADMIN_PASSWORD="sustituye-por-una-contraseña-propia"
SIGEM_DEMO_MODE=false
SIGEM_ALLOW_SYNTHETIC_DATA=false
```

**Alternativa con MariaDB en XAMPP.** Inicia el módulo de base de datos de XAMPP y crea un esquema vacío, por ejemplo `kollasuyo_v2`, desde phpMyAdmin. En `.env` usa `DB_CONNECTION=mariadb`, `DB_HOST=127.0.0.1`, `DB_PORT=3306` o el puerto configurado, `DB_DATABASE=kollasuyo_v2` y las credenciales locales. Si XAMPP trae un PHP anterior a 8.3, ejecuta Composer y Artisan con tu PHP 8.3 instalado por separado.

### 2. Configurar el motor de Holt y arrancar

```powershell
py -3.14 -m venv .\storage\app\holt-venv
& .\storage\app\holt-venv\Scripts\python.exe -m pip install -r python/requirements.txt
(Resolve-Path .\storage\app\holt-venv\Scripts\python.exe).Path.Replace('\', '/')
```

Copia la ruta anterior en `.env`, entre comillas y con barras `/`. Por ejemplo, `SIGEM_PYTHON_EXECUTABLE="C:/ruta/PROYECTO_SIGEM/storage/app/holt-venv/Scripts/python.exe"`.

```powershell
composer install
npm ci
php artisan key:generate
php artisan config:clear
php artisan migrate --seed
npm run build
php artisan serve --host=127.0.0.1 --port=8000
```

Abre [el inicio de sesión](http://127.0.0.1:8000/login) e ingresa con el correo y la contraseña que configuraste. El seeder inicializa el administrador, los cuatro circuitos y el catálogo de 24 iglesias.

El [cliente móvil en el navegador](http://127.0.0.1:8000/movil/) se puede reconstruir con `npm run mobile:build`. La compilación del APK requiere además el entorno Android de Capacitor.

## Importar la versión V2 y verificar Holt

El archivo `CONTEOS_RECOPILADOS_KOLLASUYO_2023_2025_V2.csv` se entrega por separado. Contiene 864 filas para las 24 iglesias, de enero de 2023 a diciembre de 2025. Usa la base local recién creada para revisar esta versión con los periodos completos.

1. Ingresa con el administrador y abre **Análisis estratégico → Carga Datos Históricos**.
2. Selecciona el CSV. En **Fuente institucional autorizada**, registra la entidad o el documento que autoriza los cortes. En **Versión de los registros**, escribe `2023-2025-v2`. Puedes incluir la fecha o referencia de la revisión en **Observaciones de revisión**.
3. Si confirmaste la procedencia y la revisión institucional de los cortes, marca la confirmación y pulsa **Importar registros revisados**. En una base nueva, deja sin marcar las opciones de sustitución.
4. Comprueba que la carga aceptó los 864 cortes. En **Pronóstico Holt**, verifica que la serie disponible indique 36 totales mensuales distritales. Elige 6 meses y pulsa **Evaluar y pronosticar**.
5. Selecciona cada método en la tabla de resultados para cambiar su gráfica. Compara el **Error Absoluto Medio (MAE)** y la **Raíz del Error Cuadrático Medio (RMSE)** sobre los mismos meses reservados.

Si la importación encuentra un corte institucional validado o cerrado para la misma iglesia y el mismo mes, cancela toda la operación y protege los registros previos. Para cotejar V2, utiliza otro archivo SQLite o un esquema MariaDB vacío como el descrito arriba. Los CSV sintéticos se ejecutan en **Pronóstico Holt → Probar Holt con un CSV** y se identifican como pruebas temporales.

## Datos y privacidad

Conserva el archivo `.env`, las bases de datos locales, los archivos de conteos y las exportaciones con datos personales fuera del repositorio público. La configuración, el código y el catálogo base se obtienen al clonar. El CSV V2 y las credenciales se gestionan por separado.

## Verificación

```powershell
php artisan test --compact
& .\storage\app\holt-venv\Scripts\python.exe -m unittest discover -s tests/python -v
npm run mobile:test
```

Las pruebas predictivas verifican el protocolo temporal, la comparación de cuatro métodos, el rechazo de cortes incompletos, la continuidad mensual y la identificación de datos sintéticos.

## Tecnologías

- Laravel 13, PHP y arquitectura MVC.
- Blade, AdminLTE y Bootstrap.
- MariaDB como base relacional del entorno XAMPP y SQLite para pruebas y desarrollo.
- Capacitor para empaquetar el cliente móvil.
- Python, pandas, NumPy y statsmodels para el componente predictivo.
