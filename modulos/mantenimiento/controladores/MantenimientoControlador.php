<?php
// API REST del módulo de mantenimiento.
// Rutas: index.php?r=mantenimiento/<accion>
class MantenimientoControlador extends Controlador
{
    // GET index.php?r=mantenimiento/index&q=ABC12D
    public function index(): void
    {
        $this->soloMetodo('GET');
        if (!$this->autorizarApi(['mecanico', 'admin'])) {
            return;
        }

        try {
            $modelo = $this->modelo('MantenimientoModelo');
            $busqueda = trim((string) ($_GET['q'] ?? ''));
            $motos = $modelo->listarConGarantia($busqueda);

            $this->json([
                'ok' => true,
                'datos' => $motos,
                'meta' => [
                    'total' => count($motos),
                    'busqueda' => $busqueda,
                    'tope_garantia' => MantenimientoModelo::TOPE_GARANTIA,
                ],
            ]);
        } catch (Throwable $e) {
            $this->errorServidor($e);
        }
    }

    // GET index.php?r=mantenimiento/mostrar&id=1
    public function mostrar(): void
    {
        $this->soloMetodo('GET');
        if (!$this->autorizarApi(['mecanico', 'admin'])) {
            return;
        }

        $idMoto = $this->obtenerId();
        if ($idMoto <= 0) {
            $this->json(['ok' => false, 'error' => 'Debes enviar un id de moto válido.'], 400);
            return;
        }

        try {
            $modelo = $this->modelo('MantenimientoModelo');
            $moto = $modelo->buscarPorId($idMoto);

            if ($moto === null) {
                $this->json(['ok' => false, 'error' => 'No se encontró la motocicleta.'], 404);
                return;
            }

            $this->json([
                'ok' => true,
                'datos' => $moto,
                'meta' => [
                    'tope_garantia' => MantenimientoModelo::TOPE_GARANTIA,
                ],
            ]);
        } catch (Throwable $e) {
            $this->errorServidor($e);
        }
    }

    // POST index.php?r=mantenimiento/registrar
    public function registrar(): void
    {
        $this->soloMetodo('POST');
        if (!$this->autorizarApi(['mecanico', 'admin'])) {
            return;
        }

        try {
            $modelo = $this->modelo('MantenimientoModelo');
            $usuario = $this->usuario();
            $datos = $this->datosSolicitud();
            $resultado = $modelo->registrar($datos, (int) ($usuario['id'] ?? 0));

            $moto = $modelo->buscarPorId((int) $resultado['id_moto']);

            $this->json([
                'ok' => true,
                'mensaje' => $this->mensajeExito($resultado),
                'datos' => [
                    'registro' => $resultado,
                    'moto' => $moto,
                ],
            ], 201);
        } catch (InvalidArgumentException $e) {
            $this->json(['ok' => false, 'error' => $e->getMessage()], 422);
        } catch (RuntimeException $e) {
            $this->json(['ok' => false, 'error' => $e->getMessage()], 404);
        } catch (Throwable $e) {
            $this->errorServidor($e);
        }
    }

    // Valida que la petición use el método HTTP esperado.
    private function soloMetodo(string $metodo): void
    {
        $actual = strtoupper($_SERVER['REQUEST_METHOD'] ?? 'GET');
        if ($actual === $metodo) {
            return;
        }

        header('Allow: ' . $metodo);
        $this->json([
            'ok' => false,
            'error' => "Método no permitido. Usa {$metodo}.",
        ], 405);
        exit;
    }

    // Autenticación para API: responde JSON en lugar de redirigir.
    private function autorizarApi(array $roles = []): bool
    {
        $usuario = $this->usuario();
        if ($usuario === null) {
            $this->json([
                'ok' => false,
                'error' => 'No autenticado. Inicia sesión para continuar.',
            ], 401);
            return false;
        }

        if ($roles && !in_array($usuario['rol'], $roles, true)) {
            $this->json([
                'ok' => false,
                'error' => 'No tienes permiso para realizar esta acción.',
            ], 403);
            return false;
        }

        return true;
    }

    // Lee datos JSON o formulario, según el Content-Type.
    private function datosSolicitud(): array
    {
        $contentType = $_SERVER['CONTENT_TYPE'] ?? $_SERVER['HTTP_CONTENT_TYPE'] ?? '';
        $datos = [];

        if (stripos($contentType, 'application/json') !== false) {
            $cuerpo = file_get_contents('php://input');
            if ($cuerpo === false || trim($cuerpo) === '') {
                $datos = [];
            } else {
                $datos = json_decode($cuerpo, true);
                if (json_last_error() !== JSON_ERROR_NONE || !is_array($datos)) {
                    throw new InvalidArgumentException('El cuerpo JSON no es válido.');
                }
            }
        } elseif (!empty($_POST)) {
            $datos = $_POST;
        } else {
            $cuerpo = file_get_contents('php://input');
            if ($cuerpo !== false && trim($cuerpo) !== '') {
                $decodificado = json_decode($cuerpo, true);
                if (json_last_error() === JSON_ERROR_NONE && is_array($decodificado)) {
                    $datos = $decodificado;
                }
            }
            if (!$datos) {
                $datos = $_POST;
            }
        }

        return $this->normalizarLineas($datos);
    }

    // Acepta lineas como arreglo de objetos (API) o campos linea_*[] (formulario).
    private function normalizarLineas(array $datos): array
    {
        if (isset($datos['lineas']) && is_array($datos['lineas'])) {
            $tipos = [];
            $descripciones = [];
            $cantidades = [];
            $valores = [];

            foreach ($datos['lineas'] as $linea) {
                if (!is_array($linea)) {
                    continue;
                }
                $tipos[] = $linea['tipo'] ?? '';
                $descripciones[] = $linea['descripcion'] ?? '';
                $cantidades[] = $linea['cantidad'] ?? '';
                $valores[] = $linea['valor_unitario'] ?? ($linea['valor'] ?? '');
            }

            $datos['linea_tipo'] = $tipos;
            $datos['linea_desc'] = $descripciones;
            $datos['linea_cant'] = $cantidades;
            $datos['linea_valor'] = $valores;
        }

        return $datos;
    }

    private function obtenerId(): int
    {
        $id = $_GET['id'] ?? $_GET['moto_id'] ?? 0;
        return is_numeric($id) ? (int) $id : 0;
    }

    private function mensajeExito(array $resultado): string
    {
        $placa = (string) ($resultado['placa'] ?? '');
        $garantia = !empty($resultado['es_garantia']);
        $servicio = (int) ($resultado['numero_servicio'] ?? 0);
        $total = (float) ($resultado['total'] ?? 0);
        $pesos = '$' . number_format($total, 0, ',', '.');

        $regla = $garantia
            ? 'Servicio de garantía: la mano de obra no se cobró.'
            : 'Servicio pagado: se cobró la mano de obra.';

        return "Servicio #{$servicio} registrado para la moto {$placa}. {$regla} Total: {$pesos}.";
    }

    private function errorServidor(Throwable $e): void
    {
        $mensaje = $e instanceof PDOException
            ? 'Error interno al procesar la solicitud.'
            : 'Ocurrió un error inesperado.';

        $this->json(['ok' => false, 'error' => $mensaje], 500);
    }
}
