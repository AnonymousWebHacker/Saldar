# Catálogo de módulos de Saldar

Administración → Módulos muestra las fichas de Saldar aun cuando el catálogo de
InvoiceShelf esté caído y la instalación no tenga módulos instalados. En una
instalación gestionada se conserva el catálogo del proveedor. El acceso al
catálogo y la instalación siguen sujetos al permiso de administración de módulos.

Las fichas se mantienen en `config/saldar_marketplace.php` y sus portadas en
`resources/static/img/module-catalog/`. Una versión en la ficha identifica el
módulo conocido. El botón se habilita cuando existe una publicación firmada y
compatible para el canal de la instalación. El catálogo propio no requiere
emparejamiento con InvoiceShelf.

## Registro público

Por defecto Saldar consulta `marketplace/registry.json` de la rama pública
`3.1` mediante HTTPS, sin token. Conserva la respuesta durante cinco minutos.
Si la fuente falla, las fichas siguen visibles y el registro propio deja de
ofrecer descargas al expirar la caché. La firma y la caducidad de cada publicación
se comprueban aunque el catálogo esté en caché.

La distribución incorpora las claves públicas aprobadas en
`config/saldar_marketplace.php`. Antes de publicar por primera vez se debe
incorporar la clave pública del firmante oficial. Hasta entonces las fichas
quedan pendientes. Cada instalación puede sustituir la URL y la lista de
hosts con `SALDAR_MARKETPLACE_REGISTRY_URL` y
`SALDAR_MARKETPLACE_REGISTRY_HOSTS`. El archivo local, cuando se configura,
prevalece sobre la fuente HTTPS.

## Entregar un paquete

1. Construir el ZIP mediante el SDK `InvoiceShelf/modules`, con una única raíz que
   coincida con `module_name`. Validar el paquete, sus licencias, dependencias y
   migraciones. Publicar una versión nueva si el contenido del paquete cambió.
2. Firmar el manifiesto canónico del SDK fuera de la aplicación. Firmar su
   identidad, canal, requisitos y los bytes y SHA-256 del ZIP. Distribuir el ZIP
   en una URL HTTPS pública. GitHub Releases puede redirigir al host del
   artefacto. Saldar permite hasta tres saltos, valida cada host contra la lista
   explícita y fija su IP pública para la conexión. El proceso de Saldar no
   necesita credenciales para leerlo. El descargador requiere cURL.
3. Incorporar la clave pública Ed25519 del firmante en la distribución.
   Para registros propios, `SALDAR_MARKETPLACE_PUBLIC_KEYS` admite un mapa JSON
   de identificador a clave pública en base64.
   `SALDAR_MARKETPLACE_ARTIFACT_HOSTS` acepta dominios exactos separados por
   comas. De fábrica incluye los hosts de GitHub Releases. La clave privada
   queda en el entorno de firma.
4. Publicar el JSON en el registro público o indicar la ruta absoluta de un
   archivo local legible por PHP y fuera del directorio público con
   `SALDAR_MARKETPLACE_RELEASES_FILE`. Su estructura es
   `{ "<slug>": { "<channel>": <release envelope> } }`. El sobre usa el formato
   existente del marketplace (`success`, `manifest`, `signature`, `key_id`,
   `release_state` y `artifact`). El artefacto incluye `bytes`, `sha256`,
   `download_url` y `expires_at`. Actualizar los sobres antes de que expiren y
   retirar el sobre si su publicación se revoca. Cambiar la ruta o las claves
   requiere refrescar la caché de configuración.

El repositorio privado de SMS Manager puede conservarse privado. Para activarlo
en el catálogo hace falta una distribución autorizada del ZIP por separado.
Un archivo de código fuente o un ZIP sin manifiesto de publicación firmado no
habilita la instalación de ninguno de los cuatro módulos.
