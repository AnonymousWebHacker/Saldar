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

## Entregar un paquete

1. Construir el ZIP mediante el SDK `InvoiceShelf/modules`, con una única raíz que
   coincida con `module_name`. Validar el paquete, sus licencias, dependencias y
   migraciones. Publicar una versión nueva si el contenido del paquete cambió.
2. Firmar el manifiesto canónico del SDK fuera de la aplicación. Firmar su
   identidad, canal, requisitos y los bytes y SHA-256 del ZIP. Distribuir el ZIP
   en una URL HTTPS pública sin redirecciones. El proceso de Saldar no necesita
   credenciales para leerlo.
3. Configurar `SALDAR_MARKETPLACE_PUBLIC_KEYS` como un mapa JSON de identificador
   a clave pública Ed25519 en base64, y `SALDAR_MARKETPLACE_ARTIFACT_HOSTS` como
   lista de dominios exactos separados por comas. El servidor de la aplicación
   nunca necesita la clave privada de firma.
4. Mantener un archivo JSON de registro controlado por el operador, legible por
   PHP y fuera del directorio público. Indicar su ruta absoluta en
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
