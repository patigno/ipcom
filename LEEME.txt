REGISTRO DE IPs POR VLAN  (PHP 7.4+ y MySQL/MariaDB)

INSTALACIÓN
1. Cree la base de datos y un usuario en MySQL:
     CREATE DATABASE ipam CHARACTER SET utf8mb4;
     CREATE USER 'ipam_user'@'localhost' IDENTIFIED BY 'su_clave_segura';
     GRANT ALL ON ipam.* TO 'ipam_user'@'localhost';
2. Copie esta carpeta al servidor web (Apache/Nginx con PHP).
3. Edite config.php con los datos de la base de datos.
4. Abra http://su-servidor/ipam/install.php  -> crea las tablas y el administrador.
5. ELIMINE install.php del servidor.
6. Ingrese por login.php, vaya a "VLANs", cree una VLAN con su red (ej. 192.168.10.0/24)
   y pulse "Generar rango" para cargar todas las IPs. Luego edite cada IP desde "Direcciones".

RECOMENDACIONES
- Use HTTPS (las claves viajan por el formulario de login).
- Las claves se guardan con password_hash (bcrypt/argon).
- Roles: Administrador (VLANs, accesos, eliminar IPs) y Editor (solo edita IPs).
