<?php

use Slim\Routing\RouteCollectorProxy;
use App\Controllers\PagamentoController;

return function (RouteCollectorProxy $group) {
    // Pagamento é sempre de uma mensalidade (registrar e estornar). Não existe pagamento avulso:
    // qualquer outro recebimento ou gasto é lançado no caixa (financeiro da horta/associação).
    $group->group('/pagamentos', function (RouteCollectorProxy $group) {
        $group->get('', [PagamentoController::class, 'list']);
        $group->get('/{id}', [PagamentoController::class, 'get']);
        $group->post('/mensalidade', [PagamentoController::class, 'registrarMensalidade']);
        $group->delete('/{id}', [PagamentoController::class, 'delete']);
    });
};
