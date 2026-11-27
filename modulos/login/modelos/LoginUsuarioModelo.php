<?php
// Tabla usuario (ver sección "MÓDULO: login" en database/motocons.sql).
class LoginUsuarioModelo extends Modelo
{
    public function buscarPorCorreo(string $correo): ?array
    {
        $filas = $this->consultar(
            'SELECT id, nombre, correo, clave, rol, activo FROM usuario WHERE correo = ? LIMIT 1',
            [$correo]
        );
        return $filas[0] ?? null;
    }

    public function existeCorreo(string $correo): bool
    {
        $filas = $this->consultar('SELECT id FROM usuario WHERE correo = ? LIMIT 1', [$correo]);
        return !empty($filas);
    }

    public function crear(string $nombre, string $correo, string $claveHash, string $rol = 'cliente'): int
    {
        $this->ejecutar(
            'INSERT INTO usuario (nombre, correo, clave, rol, activo) VALUES (?, ?, ?, ?, 1)',
            [$nombre, $correo, $claveHash, $rol]
        );

        return (int) $this->db->lastInsertId();
    }
}
