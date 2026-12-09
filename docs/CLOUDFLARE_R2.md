# Decisión Arquitectónica (ADR): Almacenamiento en Cloudflare R2

**Estado:** Aprobado para producción y obligatorio para la etapa de Portal Web público.  
**Fecha:** 2026-12-09

## Contexto

InmoApp funciona como plataforma SaaS multi-inmobiliaria (`agencies`) desplegada en Railway (filesystem efímero entre redeploys salvo Volume explícito). Los activos persistentes incluyen:

1. **Contratos adjuntos** (PDF/DOCX/ODT) de cada inmobiliaria (`agencies/{agency_id}/contracts/...`).
2. **Logos y assets de marca blanca** de cada inmobiliaria (`agencies/{agency_id}/branding/...`).
3. **Galerías de fotos de propiedades** (próximo módulo de Portal Web público en dominios propios `myinmobiliaria.com.ar`).

## Decisión

El almacenamiento en producción **deberá implementarse sobre Cloudflare R2** (object storage S3-compatible con costo cero de egresos/tráfico).

Mientras tanto, todo el código del Backend ya abstrae los discos mediante configuración en `config/filesystems.php`:

- `CONTRACTS_DISK` (default `local`, en producción pasar a `r2` o bucket privado dedicado)
- `AGENCY_ASSETS_DISK` (default `public`, en producción pasar a `r2` con dominio público/CDN)

## Pasos para activar Cloudflare R2

1. Instalar el adaptador S3 en `Backend/`:
   ```bash
   composer require league/flysystem-aws-s3-v3 "^3.0"
   ```
2. Crear el bucket en Cloudflare R2 (y opcionalmente un subdominio público, ej. `https://assets.inmoapp.com`, para logos y futuras fotos de propiedades; los contratos se mantienen privados servidos por `ContractFileController`).
3. Configurar en `.env` (o variables de entorno de Railway):
   ```env
   CONTRACTS_DISK=r2
   AGENCY_ASSETS_DISK=r2

   R2_ACCESS_KEY_ID=<access_key>
   R2_SECRET_ACCESS_KEY=<secret_key>
   R2_BUCKET=<nombre_bucket>
   R2_ENDPOINT=https://<account_id>.r2.cloudflarestorage.com
   R2_URL=https://assets.inmoapp.com
   ```
4. Migrar los archivos históricos de `SC Inmobiliaria` desde `storage/app/private/contracts/` al bucket respetando los mismos paths relativos (`contracts/...`) almacenados en `contracts.file_path`.
