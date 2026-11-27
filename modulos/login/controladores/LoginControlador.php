<?php
// Login común para todos los módulos. Para proteger una página de tu módulo
// usa $this->requiereLogin() (está en core/Controlador.php).
// También expone endpoints REST JSON para auth (apiEntrar, apiRegistrar, apiSalir, apiYo).
class LoginControlador extends Controlador
{
    private const ROLES_REGISTRO = ['cliente', 'mecanico', 'vendedor', 'admin'];

    // index.php?r=login/index
    public function index(): void
    {
        if ($this->usuario()) {
            $this->redirigir('inicio/index');
        }
        $this->vista('index', ['error' => null, 'correo' => '']);
    }

    // index.php?r=login/entrar (POST del formulario web)
    public function entrar(): void
    {
        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            $this->redirigir('login/index');
        }
        $correo = trim($_POST['correo'] ?? '');
        $clave = $_POST['clave'] ?? '';

        $usuario = $this->modelo('LoginUsuarioModelo')->buscarPorCorreo($correo);

        if (!$usuario || !$usuario['activo'] || !password_verify($clave, $usuario['clave'])) {
            $this->vista('index', ['error' => 'Correo o contraseña incorrectos.', 'correo' => $correo]);
            return;
        }

        session_regenerate_id(true);
        $_SESSION['usuario'] = [
            'id' => $usuario['id'],
            'nombre' => $usuario['nombre'],
            'correo' => $usuario['correo'],
            'rol' => $usuario['rol'],
        ];
        $volverA = $_SESSION['volver_a'] ?? 'inicio/index';
        unset($_SESSION['volver_a']);
        $this->redirigir($volverA);
    }

    // index.php?r=login/salir
    public function salir(): void
    {
        $this->cerrarSesion();
        $this->redirigir('login/index');
    }

    // POST index.php?r=login/apiEntrar
    public function apiEntrar(): void
    {
        $this->soloMetodo('POST');

        try {
            $datos = $this->datosSolicitud();
            $correo = trim((string) ($datos['correo'] ?? ''));
            $clave = (string) ($datos['clave'] ?? '');

            if ($correo === '' || $clave === '') {
                $this->json(['ok' => false, 'error' => 'Correo y clave son obligatorios.'], 422);
                return;
            }

            $modelo = $this->modelo('LoginUsuarioModelo');
            $usuario = $modelo->buscarPorCorreo($correo);

            if (!$usuario || !$usuario['activo'] || !password_verify($clave, $usuario['clave'])) {
                $this->json(['ok' => false, 'error' => 'Correo o contraseña incorrectos.'], 401);
                return;
            }

            session_regenerate_id(true);
            $_SESSION['usuario'] = $this->usuarioPublico($usuario);
            unset($_SESSION['volver_a']);

            $this->json([
                'ok' => true,
                'mensaje' => 'Inicio de sesión exitoso.',
                'datos' => ['usuario' => $_SESSION['usuario']],
            ]);
        } catch (InvalidArgumentException $e) {
            $this->json(['ok' => false, 'error' => $e->getMessage()], 400);
        } catch (Throwable $e) {
            $this->errorServidor($e);
        }
    }

    // POST index.php?r=login/apiRegistrar
    public function apiRegistrar(): void
    {
        $this->soloMetodo('POST');

        try {
            $datos = $this->datosSolicitud();
            $nombre = trim((string) ($datos['nombre'] ?? ''));
            $correo = trim((string) ($datos['correo'] ?? ''));
            $clave = (string) ($datos['clave'] ?? '');
            $rol = strtolower(trim((string) ($datos['rol'] ?? 'cliente')));

            if ($nombre === '' || $correo === '' || $clave === '') {
                $this->json(['ok' => false, 'error' => 'Nombre, correo y clave son obligatorios.'], 422);
                return;
            }
            if (!filter_var($correo, FILTER_VALIDATE_EMAIL)) {
                $this->json(['ok' => false, 'error' => 'El correo no es válido.'], 422);
                return;
            }
            if (strlen($clave) < 6) {
                $this->json(['ok' => false, 'error' => 'La clave debe tener al menos 6 caracteres.'], 422);
                return;
            }
            if (!in_array($rol, self::ROLES_REGISTRO, true)) {
                $this->json(['ok' => false, 'error' => 'Rol no permitido.'], 422);
                return;
            }

            $modelo = $this->modelo('LoginUsuarioModelo');
            if ($modelo->existeCorreo($correo)) {
                $this->json(['ok' => false, 'error' => 'El correo ya está registrado.'], 409);
                return;
            }

            $id = $modelo->crear($nombre, $correo, password_hash($clave, PASSWORD_DEFAULT), $rol);
            $usuario = [
                'id' => $id,
                'nombre' => $nombre,
                'correo' => $correo,
                'rol' => $rol,
            ];

            session_regenerate_id(true);
            $_SESSION['usuario'] = $usuario;
            unset($_SESSION['volver_a']);

            $this->json([
                'ok' => true,
                'mensaje' => 'Usuario registrado correctamente.',
                'datos' => ['usuario' => $usuario],
            ], 201);
        } catch (InvalidArgumentException $e) {
            $this->json(['ok' => false, 'error' => $e->getMessage()], 400);
        } catch (Throwable $e) {
            $this->errorServidor($e);
        }
    }

    // GET index.php?r=login/apiYo
    public function apiYo(): void
    {
        $this->soloMetodo('GET');
        $usuario = $this->usuario();

        if ($usuario === null) {
            $this->json(['ok' => false, 'error' => 'No autenticado.'], 401);
            return;
        }

        $this->json(['ok' => true, 'datos' => ['usuario' => $usuario]]);
    }

    // POST index.php?r=login/apiSalir
    public function apiSalir(): void
    {
        $this->soloMetodo('POST');
        $this->cerrarSesion();
        $this->json(['ok' => true, 'mensaje' => 'Sesión cerrada correctamente.']);
    }

    private function usuarioPublico(array $usuario): array
    {
        return [
            'id' => (int) $usuario['id'],
            'nombre' => (string) $usuario['nombre'],
            'correo' => (string) $usuario['correo'],
            'rol' => (string) $usuario['rol'],
        ];
    }

    private function cerrarSesion(): void
    {
        $_SESSION = [];
        if (ini_get('session.use_cookies')) {
            $params = session_get_cookie_params();
            setcookie(session_name(), '', time() - 42000, $params['path'], $params['domain'], $params['secure'], $params['httponly']);
        }
        session_destroy();
    }

    private function soloMetodo(string $metodo): void
    {
        $actual = strtoupper($_SERVER['REQUEST_METHOD'] ?? 'GET');
        if ($actual === $metodo) {
            return;
        }

        header('Allow: ' . $metodo);
        $this->json(['ok' => false, 'error' => "Método no permitido. Usa {$metodo}."], 405);
        exit;
    }

    private function datosSolicitud(): array
    {
        $contentType = $_SERVER['CONTENT_TYPE'] ?? $_SERVER['HTTP_CONTENT_TYPE'] ?? '';
        if (stripos($contentType, 'application/json') !== false) {
            $cuerpo = file_get_contents('php://input');
            if ($cuerpo === false || trim($cuerpo) === '') {
                return [];
            }
            $datos = json_decode($cuerpo, true);
            if (json_last_error() !== JSON_ERROR_NONE || !is_array($datos)) {
                throw new InvalidArgumentException('El cuerpo JSON no es válido.');
            }
            return $datos;
        }

        if (!empty($_POST)) {
            return $_POST;
        }

        $cuerpo = file_get_contents('php://input');
        if ($cuerpo !== false && trim($cuerpo) !== '') {
            $datos = json_decode($cuerpo, true);
            if (json_last_error() === JSON_ERROR_NONE && is_array($datos)) {
                return $datos;
            }
        }

        return $_POST;
    }

    private function errorServidor(Throwable $e): void
    {
        $mensaje = $e instanceof PDOException
            ? 'Error interno al procesar la solicitud.'
            : 'Ocurrió un error inesperado.';
        $this->json(['ok' => false, 'error' => $mensaje], 500);
    }
}
