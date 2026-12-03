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

## Instalación rápida

Requisitos:

- PHP 8.3 o superior y Composer.
- Node.js 22.12 o superior y npm.
- Python y las dependencias de `python/requirements.txt`.
- MariaDB para usar la base con XAMPP o SQLite para una instalación limpia de desarrollo.

Desde PowerShell:

```powershell
git clone --branch codex/completar-perfil-sigem https://github.com/Ronald666fsociety/PROYECTO_SIGEM.git
Set-Location PROYECTO_SIGEM
Copy-Item .env.example .env
composer install
npm ci
php artisan key:generate
```

Edita `.env` antes de ejecutar las migraciones. Para una base nueva en SQLite, configura `DB_CONNECTION=sqlite` y elimina la línea `DB_DATABASE` para usar `database/database.sqlite`. Crea el archivo si aún no existe. Para usar MariaDB en XAMPP, arranca el servicio, crea una base para esta instalación y configura la conexión con sus credenciales. Define `SIGEM_ADMIN_EMAIL` y `SIGEM_ADMIN_PASSWORD` antes de inicializar.

```powershell
php artisan migrate --seed
python -m pip install -r python/requirements.txt
npm run build
php artisan serve
```

Abre `http://127.0.0.1:8000/login`. La vista móvil en el navegador está en `http://127.0.0.1:8000/movil/`. Para compilar esa vista a partir de `resources/mobile/`, ejecuta `npm run mobile:build`. Empaquetar un APK requiere además el proyecto nativo de Capacitor y la configuración de firma.

## Datos y privacidad

El repositorio no contiene:

- El archivo `.env`.
- La base de datos local, sea SQLite o MariaDB.
- Datos personales de miembros o usuarios.
- Conteos sintéticos o históricos institucionales.
- Resultados temporales del modelo.

La estructura de cuatro circuitos y 24 iglesias se crea con el seeder. Los conteos históricos deben importarse desde una fuente institucional autorizada.

## Verificación

```powershell
php artisan test --compact
python -m unittest discover -s tests/python -v
npm run mobile:test
```

Las pruebas predictivas verifican el protocolo temporal, la comparación de cuatro métodos, el rechazo de cortes incompletos, la continuidad mensual y la identificación de datos sintéticos.

## Tecnologías

- Laravel 13, PHP y arquitectura MVC.
- Blade, AdminLTE y Bootstrap.
- MariaDB como base relacional del entorno XAMPP y SQLite para pruebas y desarrollo.
- Capacitor para empaquetar el cliente móvil.
- Python, pandas, NumPy y statsmodels para el componente predictivo.
