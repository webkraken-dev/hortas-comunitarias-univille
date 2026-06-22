<?php

namespace App\Controllers;

use Psr\Http\Message\ServerRequestInterface as Request;
use Psr\Http\Message\ResponseInterface as Response;
use App\Services\HortaService;

class HortaController
{
    protected HortaService $hortaService;

    public function __construct(HortaService $hortaService)
    {
        $this->hortaService = $hortaService;
    }

    private function getPayloadUsuarioLogado(Request $request): array
    {
        return [
            'usuario_uuid' => $request->getAttribute('usuario_uuid'),
            'cargo_uuid' => $request->getAttribute('cargo_uuid'),
            'associacao_uuid' => $request->getAttribute('associacao_uuid'),
            'horta_uuid' => $request->getAttribute('horta_uuid'),
        ];
    }

    private function formatHorta($horta): array
    {
        $associacao = $horta->associacao ?? null;
        $administrador = $horta->administrador ?? null;
        $tesoureiro = $horta->tesoureiro ?? null;

        return [
            'id' => $horta->uuid,
            'uuid' => $horta->uuid,
            'nome' => $horta->nome_da_horta,
            'nome_da_horta' => $horta->nome_da_horta,
            'localizacao' => $horta->endereco->logradouro ?? null,
            'telefone' => $horta->telefone_de_contato ?? null,
            'administrador' => $administrador?->nome_completo,
            'administrador_uuid' => $horta->administrador_uuid ?? null,
            'tesoureiro' => $tesoureiro?->nome_completo,
            'tesoureiro_uuid' => $horta->tesoureiro_uuid ?? null,
            'endereco_uuid' => $horta->endereco_uuid,
            'associacao_vinculada_uuid' => $horta->associacao_vinculada_uuid,
            'associacao_nome' => $associacao
                ? ($associacao->razao_social ?? $associacao->nome_fantasia ?? null)
                : null,
            'canteiros_count' => (int) ($horta->canteiros_count ?? 0),
            'percentual_taxa_associado' => $horta->percentual_taxa_associado,
            'tipo_de_liberacao' => $horta->tipo_de_liberacao,
            'status_da_horta' => $horta->status_da_horta ?? 'ativo',
            'status' => $this->hortaService->resolveStatus($horta),
            'excluido' => $horta->excluido,
            'data_de_criacao' => $horta->data_de_criacao,
            'data_de_ultima_alteracao' => $horta->data_de_ultima_alteracao,
        ];
    }

    public function list(Request $request, Response $response)
    {
        $payloadUsuarioLogado = $this->getPayloadUsuarioLogado($request);
        $hortas = $this->hortaService->findAllForListing([], $payloadUsuarioLogado);

        $hortasFormatadas = $hortas->map(fn($horta) => $this->formatHorta($horta));

        $response->getBody()->write(json_encode($hortasFormatadas));
        return $response->withStatus(200);
    }

    public function estatisticas(Request $request, Response $response)
    {
        $payloadUsuarioLogado = $this->getPayloadUsuarioLogado($request);
        $estatisticas = $this->hortaService->getEstatisticas($payloadUsuarioLogado);

        $response->getBody()->write(json_encode($estatisticas));
        return $response->withStatus(200);
    }

    public function responsaveisDisponiveis(Request $request, Response $response)
    {
        $payloadUsuarioLogado = $this->getPayloadUsuarioLogado($request);
        $responsaveis = $this->hortaService->findResponsaveisDisponiveis($payloadUsuarioLogado);

        $response->getBody()->write(json_encode($responsaveis));
        return $response->withStatus(200);
    }

    public function get(Request $request, Response $response, array $args)
    {
        $payloadUsuarioLogado = $this->getPayloadUsuarioLogado($request);
        $horta = $this->hortaService->findByUuid($args['uuid'], $payloadUsuarioLogado);
        if (!$horta) return $response->withStatus(404);

        $horta->load(['endereco', 'associacao', 'administrador', 'tesoureiro']);
        $horta->canteiros_count = $this->hortaService->countCanteirosPorHorta(
            $horta->uuid,
            $payloadUsuarioLogado
        );

        $response->getBody()->write(json_encode($this->formatHorta($horta)));
        return $response->withStatus(200);
    }

    public function create(Request $request, Response $response)
    {
        $payloadUsuarioLogado = $this->getPayloadUsuarioLogado($request);
        $data = (array)$request->getParsedBody();
        $horta = $this->hortaService->create($data, $payloadUsuarioLogado);

        $horta->load(['endereco', 'associacao', 'administrador', 'tesoureiro']);
        $horta->canteiros_count = 0;

        $response->getBody()->write(json_encode($this->formatHorta($horta)));
        return $response->withStatus(201);
    }

    public function update(Request $request, Response $response, array $args)
    {
        $payloadUsuarioLogado = $this->getPayloadUsuarioLogado($request);
        $data = (array)$request->getParsedBody();
        $horta = $this->hortaService->update($args['uuid'], $data, $payloadUsuarioLogado);

        $horta->load(['endereco', 'associacao', 'administrador', 'tesoureiro']);
        $horta->canteiros_count = $this->hortaService->countCanteirosPorHorta(
            $horta->uuid,
            $payloadUsuarioLogado
        );

        $response->getBody()->write(json_encode($this->formatHorta($horta)));
        return $response->withStatus(200);
    }

    public function delete(Request $request, Response $response, array $args)
    {
        $payloadUsuarioLogado = $this->getPayloadUsuarioLogado($request);
        $this->hortaService->delete($args['uuid'], $payloadUsuarioLogado);

        $response->getBody()->write(json_encode([
            "message" => "Registro UUID: " . $args['uuid'] . " excluído"
        ]));
        return $response->withStatus(200);
    }
}
