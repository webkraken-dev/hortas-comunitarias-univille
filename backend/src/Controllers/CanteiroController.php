<?php

namespace App\Controllers;

use App\Exceptions\AcessoNegadoException;
use Psr\Http\Message\ServerRequestInterface as Request;
use Psr\Http\Message\ResponseInterface as Response;
use App\Services\CanteiroService;
use App\Utils\Privacidade\PoliticaDeDadosSensiveis;
use App\Models\CanteiristaModel;
use App\Services\AtribuicaoDeCanteiroService;

class CanteiroController
{
    protected CanteiroService $canteiroService;
    protected AtribuicaoDeCanteiroService $atribuicao;

    public function __construct(
        CanteiroService $canteiroService,
        AtribuicaoDeCanteiroService $atribuicao
    ) {
        $this->canteiroService = $canteiroService;
        $this->atribuicao = $atribuicao;
    }

    // Canteirista atual do canteiro e o dia em que ele assumiu
    private function canteiristaAtual(string $canteiroUuid): array
    {
        $vinculo = $this->atribuicao->vinculoAtual($canteiroUuid);
        $canteirista = $vinculo ? $this->atribuicao->canteiristaAtual($canteiroUuid) : null;
        return [
            'canteirista_uuid' => $canteirista->uuid ?? null,
            'canteirista_nome' => $vinculo->usuario->nome_completo ?? null,
            'data_inicio_canteirista' => $vinculo ? substr((string) $vinculo->data_inicio, 0, 10) : null,
        ];
    }

    
    public function list(Request $request, Response $response)
    {
        $payloadUsuarioLogado = [
            'usuario_uuid' => $request->getAttribute('usuario_uuid'),
            'cargo_uuid' => $request->getAttribute('cargo_uuid'),
            'associacao_uuid' => $request->getAttribute('associacao_uuid'),
            'horta_uuid' => $request->getAttribute('horta_uuid'),
        ];

        $canteiros = $this->canteiroService->findAllWhere($payloadUsuarioLogado);
        
        // Formatar resposta para o frontend
        $canteirosFormatados = $canteiros->map(function($canteiro) {
            return [
                'id' => $canteiro->uuid,
                'nome' => $canteiro->numero_identificador ?? '—',
                'numero_identificador' => $canteiro->numero_identificador ?? '—',
                'area' => $canteiro->tamanho_m2 ?? 0,
                'tamanho_m2' => $canteiro->tamanho_m2 ?? 0,
                'horta_nome' => $canteiro->horta->nome_da_horta ?? '—',
                'horta_uuid' => $canteiro->horta_uuid,
                'plantio_atual' => $canteiro->plantio_atual ?? '—',
                'status' => $canteiro->status ?? 'Disponível',
                'ativo' => !$canteiro->excluido,
            ];
        });
        
        $response->getBody()->write(json_encode($canteirosFormatados));
        return $response->withStatus(200);
    }

    public function get(Request $request, Response $response, array $args)
    {
        $payloadUsuarioLogado = [
            'usuario_uuid' => $request->getAttribute('usuario_uuid'),
            'cargo_uuid' => $request->getAttribute('cargo_uuid'),
            'associacao_uuid' => $request->getAttribute('associacao_uuid'),
            'horta_uuid' => $request->getAttribute('horta_uuid'),
        ];
        try {
            $canteiro = $this->canteiroService->findByUuid($args['uuid'], $payloadUsuarioLogado);
            if (!$canteiro) return $response->withStatus(404);

            $vinculosFormatados = [];
            if ($canteiro->vinculos) {
                foreach ($canteiro->vinculos as $vinculo) {
                    $vinculosFormatados[] = [
                        'uuid' => $vinculo->uuid,
                        'usuario_uuid' => $vinculo->usuario_uuid,
                        'usuario_nome' => $vinculo->usuario->nome_completo ?? '—',
                        'tipo_vinculo' => $vinculo->tipo_vinculo,
                        'data_inicio' => $vinculo->data_inicio,
                        'data_fim' => $vinculo->data_fim,
                        'percentual_responsabilidade' => $vinculo->percentual_responsabilidade,
                        'observacoes' => $vinculo->observacoes,
                        'ativo' => (bool)$vinculo->ativo,
                    ];
                }
            }

            // Formatar resposta para o frontend
            $canteiroFormatado = [
                'id' => $canteiro->uuid,
                'nome' => $canteiro->numero_identificador ?? '',
                'numero_identificador' => $canteiro->numero_identificador ?? '',
                'area' => $canteiro->tamanho_m2 ?? 0,
                'tamanho_m2' => $canteiro->tamanho_m2 ?? 0,
                'status' => $canteiro->status ?? 'Disponível',
                'localizacao' => $canteiro->localizacao ?? '',
                'plantio_atual' => $canteiro->plantio_atual ?? '',
                'horta_uuid' => $canteiro->horta_uuid,
                'horta_nome' => $canteiro->horta->nome_da_horta ?? '',
                'ativo' => !$canteiro->excluido,
                'historico' => $vinculosFormatados,
            ] + $this->canteiristaAtual($canteiro->uuid);

            $response->getBody()->write(json_encode($canteiroFormatado));
            return $response->withStatus(200);
        } catch (AcessoNegadoException $e) {
            throw $e;
        } catch (\Exception $e) {
            $response->getBody()->write(json_encode([
                "error" => $e->getMessage()
            ]));
            return $response->withStatus(404);
        }
    }

    public function create(Request $request, Response $response)
    {
        $payloadUsuarioLogado = [
            'usuario_uuid' => $request->getAttribute('usuario_uuid'),
            'cargo_uuid' => $request->getAttribute('cargo_uuid'),
            'associacao_uuid' => $request->getAttribute('associacao_uuid'),
            'horta_uuid' => $request->getAttribute('horta_uuid'),
        ];
        $data = (array)$request->getParsedBody();
        try {
            // Canteirista é atribuído só na edição do canteiro
            $canteiro = $this->canteiroService->create($data, $payloadUsuarioLogado);

            // Formatar resposta
            $canteiroFormatado = [
                'id' => $canteiro->uuid,
                'numero_identificador' => $canteiro->numero_identificador,
                'tamanho_m2' => $canteiro->tamanho_m2,
                'status' => $canteiro->status ?? 'Disponível',
                'localizacao' => $canteiro->localizacao ?? '',
                'plantio_atual' => $canteiro->plantio_atual ?? '',
                'horta_uuid' => $canteiro->horta_uuid,
                'ativo' => !$canteiro->excluido,
            ];

            $response->getBody()->write(json_encode($canteiroFormatado));
            return $response->withStatus(201);
        } catch (AcessoNegadoException $e) {
            throw $e;
        } catch (\Exception $e) {
            $response->getBody()->write(json_encode([
                "error" => $e->getMessage()
            ]));
            return $response->withStatus(400);
        }
    }

    public function update(Request $request, Response $response, array $args)
    {
        $payloadUsuarioLogado = [
            'usuario_uuid' => $request->getAttribute('usuario_uuid'),
            'cargo_uuid' => $request->getAttribute('cargo_uuid'),
            'associacao_uuid' => $request->getAttribute('associacao_uuid'),
            'horta_uuid' => $request->getAttribute('horta_uuid'),
        ];
        $data = (array)$request->getParsedBody();
        try {
            $canteiro = $this->canteiroService->update($args['uuid'], $data, $payloadUsuarioLogado);

            // Formatar resposta
            $canteiroFormatado = [
                'id' => $canteiro->uuid,
                'numero_identificador' => $canteiro->numero_identificador,
                'tamanho_m2' => $canteiro->tamanho_m2,
                'status' => $canteiro->status ?? 'Disponível',
                'localizacao' => $canteiro->localizacao ?? '',
                'plantio_atual' => $canteiro->plantio_atual ?? '',
                'horta_uuid' => $canteiro->horta_uuid,
                'ativo' => !$canteiro->excluido,
            ] + $this->canteiristaAtual($canteiro->uuid);

            $response->getBody()->write(json_encode($canteiroFormatado));
            return $response->withStatus(200);
        } catch (AcessoNegadoException $e) {
            throw $e;
        } catch (\Exception $e) {
            $response->getBody()->write(json_encode([
                "error" => $e->getMessage()
            ]));
            return $response->withStatus(400);
        }
    }

    public function delete(Request $request, Response $response, array $args)
    {   
        $payloadUsuarioLogado = [
            'usuario_uuid' => $request->getAttribute('usuario_uuid'),
            'cargo_uuid' => $request->getAttribute('cargo_uuid'),
            'associacao_uuid' => $request->getAttribute('associacao_uuid'),
            'horta_uuid' => $request->getAttribute('horta_uuid'),
        ];
        try {
            $this->canteiroService->delete($args['uuid'], $payloadUsuarioLogado);
            
            $response->getBody()->write(json_encode([
                "message" => "Registro UUID: " . $args['uuid'] . " excluído"
            ]));
            return $response->withStatus(200);
        } catch (AcessoNegadoException $e) {
            throw $e;
        } catch (\Exception $e) {
            $response->getBody()->write(json_encode([
                "error" => $e->getMessage()
            ]));
            return $response->withStatus(400);
        }
    }

    public function getSummaryMeusCanteiros(Request $request, Response $response)
    {
        $usuarioUuid = $request->getAttribute('usuario_uuid');
        $summary = $this->canteiroService->getSummaryMeusCanteiros($usuarioUuid);

        $response->getBody()->write(json_encode($summary));
        return $response->withStatus(200);
    }

    public function getSummaryAdmin(Request $request, Response $response)
    {
        $queryParams = $request->getQueryParams();
        $hortaUuid = $queryParams['horta_uuid'] ?? null;
        $payloadUsuarioLogado = [
            'usuario_uuid' => $request->getAttribute('usuario_uuid'),
            'cargo_uuid' => $request->getAttribute('cargo_uuid'),
            'associacao_uuid' => $request->getAttribute('associacao_uuid'),
            'horta_uuid' => $request->getAttribute('horta_uuid'),
        ];
        $summary = $this->canteiroService->getSummaryAdmin($hortaUuid, $payloadUsuarioLogado);

        $response->getBody()->write(json_encode($summary));
        return $response->withStatus(200);
    }

    public function listEnhanced(Request $request, Response $response)
    {
        $queryParams = $request->getQueryParams();
        $params = [
            'search' => $queryParams['search'] ?? null,
            'status' => $queryParams['status'] ?? null,
            'horta_uuid' => $queryParams['horta_uuid'] ?? null,
        ];

        $payloadUsuarioLogado = [
            'usuario_uuid' => $request->getAttribute('usuario_uuid'),
            'cargo_uuid' => $request->getAttribute('cargo_uuid'),
            'associacao_uuid' => $request->getAttribute('associacao_uuid'),
            'horta_uuid' => $request->getAttribute('horta_uuid'),
        ];

        $canteiros = $this->canteiroService->findAllWhereEnhanced($params, $payloadUsuarioLogado);
        
        // Formatar resposta para o frontend
        $politica = PoliticaDeDadosSensiveis::daRequisicao($request);
        $canteiristasPorUsuario = CanteiristaModel::where('excluido', 0)
            ->whereIn('usuario_uuid', $canteiros->flatMap(fn($c) => $c->usuarios->pluck('uuid'))->unique()->values())
            ->pluck('uuid', 'usuario_uuid');
        $canteirosFormatados = $canteiros->map(function($canteiro) use ($politica, $canteiristasPorUsuario) {
            $usuario = $canteiro->usuarios->first();
            return [
                'id' => $canteiro->uuid,
                'numero_identificador' => $canteiro->numero_identificador ?? '—',
                'tamanho_m2' => $canteiro->tamanho_m2 ?? 0,
                'status' => $canteiro->status ?? 'Disponível',
                'localizacao' => $canteiro->localizacao ?? '',
                'plantio_atual' => $canteiro->plantio_atual ?? '',
                'horta_nome' => $canteiro->horta->nome_da_horta ?? '—',
                'horta_uuid' => $canteiro->horta_uuid,
                'usuario_responsavel' => $usuario ? $usuario->nome_completo : '—',
                'usuario_responsavel_cpf' => $usuario ? $politica->cpf($usuario->cpf, $usuario->uuid, false) : null,
                'usuario_responsavel_uuid' => $usuario ? $usuario->uuid : null,
                'usuario_responsavel_tipo_vinculo' => $usuario ? $usuario->pivot->tipo_vinculo : null,
                'usuario_responsavel_percentual' => $usuario ? $usuario->pivot->percentual_responsabilidade : null,
                'canteirista_uuid' => $usuario ? ($canteiristasPorUsuario[$usuario->uuid] ?? null) : null,
                'data_inicio_canteirista' => $usuario ? substr((string) $usuario->pivot->data_inicio, 0, 10) : null,
                'ativo' => !$canteiro->excluido,
            ];
        });
        
        $response->getBody()->write(json_encode($canteirosFormatados));
        return $response->withStatus(200);
    }
}
