<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class FinanceiroDaHortaModel extends Model
{
    protected $table = 'financeiro_da_horta';
    protected $primaryKey = 'uuid';
    public $incrementing = false;
    protected $keyType = 'string';

    public $timestamps = true;
    const CREATED_AT = 'data_de_criacao';
    const UPDATED_AT = 'data_de_ultima_alteracao';

    protected $fillable = [
        'uuid',
        'tipo',
        'valor_em_centavos',
        'descricao_do_lancamento',
        'categoria_uuid',
        'url_anexo',
        'data_do_lancamento',
        'horta_uuid',
        'pagamento_uuid',
        'excluido',
        'usuario_criador_uuid',
        'usuario_alterador_uuid',
    ];

    protected $casts = [
        'tipo' => 'integer',
        'valor_em_centavos' => 'integer',
        'excluido' => 'integer',
    ];

    // Relacionamentos
    public function horta()
    {
        return $this->belongsTo(HortaModel::class, 'horta_uuid', 'uuid');
    }

    public function categoria()
    {
        return $this->belongsTo(CategoriaFinanceiraModel::class, 'categoria_uuid', 'uuid');
    }

    public function usuarioCriador()
    {
        return $this->belongsTo(UsuarioModel::class, 'usuario_criador_uuid', 'uuid');
    }

    public function usuarioAlterador()
    {
        return $this->belongsTo(UsuarioModel::class, 'usuario_alterador_uuid', 'uuid');
    }
}
