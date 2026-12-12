<?php

namespace Tests\Unit;

use App\Services\DespachoRegraService;
use PHPUnit\Framework\TestCase;

/**
 * Cenário fictício que junta exclusividade, exclusão e reserva máxima, para
 * conferir se as lógicas batem entre si. Sem banco: regras e laudos do dia
 * são montados aqui.
 *
 * Regras (ECG):
 *  - LUIZ: exclusividade geral; exclusão do cliente Z. Reserva máxima 3.
 *  - FERNANDO: exclusividade do cliente X; exclusão do cliente Y.
 *  - FLAVIUS: exclusividade do cliente Z.
 *  - ANA: sem regra.
 */
class DespachoCenarioFicticioTest extends TestCase
{
    const ECG = 1;

    const FERNANDO = 1;
    const LUIZ = 2;
    const FLAVIUS = 3;
    const ANA = 4;

    const CLIENTE_X = 10;
    const CLIENTE_Y = 11;
    const CLIENTE_Z = 12;
    const OUTRO_CLIENTE = 13;

    const MEDICOS = [self::FERNANDO, self::LUIZ, self::FLAVIUS, self::ANA];

    public function test_cliente_x_so_fernando()
    {
        $this->assertPodem([self::FERNANDO], $this->exame(self::CLIENTE_X));
    }

    public function test_cliente_y_fernando_excluido_sobra_a_geral_do_luiz()
    {
        $this->assertPodem([self::LUIZ], $this->exame(self::CLIENTE_Y));
    }

    public function test_cliente_sem_regra_cai_na_exclusividade_geral_do_luiz()
    {
        $this->assertPodem([self::LUIZ], $this->exame(self::OUTRO_CLIENTE));
    }

    public function test_cliente_z_luiz_excluido_so_flavius()
    {
        $this->assertPodem([self::FLAVIUS], $this->exame(self::CLIENTE_Z));
    }

    public function test_luiz_abaixo_do_maximo_continua_dono()
    {
        $this->assertPodem([self::LUIZ], $this->exame(self::OUTRO_CLIENTE), [self::LUIZ => 2]);
    }

    public function test_luiz_no_maximo_libera_o_exame_para_os_outros()
    {
        $this->assertPodem(
            [self::FERNANDO, self::FLAVIUS, self::ANA],
            $this->exame(self::OUTRO_CLIENTE),
            [self::LUIZ => 3]
        );
    }

    public function test_luiz_no_maximo_nao_tira_a_exclusividade_do_fernando_em_x()
    {
        $this->assertPodem([self::FERNANDO], $this->exame(self::CLIENTE_X), [self::LUIZ => 3]);
    }

    public function test_dono_no_maximo_nao_recebe_e_a_geral_assume()
    {
        $maximas = [self::LUIZ => 3, self::FERNANDO => 2];
        $laudos = [self::FERNANDO => 2];

        $this->assertPodem([self::LUIZ], $this->exame(self::CLIENTE_X), $laudos, $maximas);
    }

    public function test_reserva_nula_nao_tem_limite()
    {
        $this->assertPodem([self::FLAVIUS], $this->exame(self::CLIENTE_Z), [self::FLAVIUS => 9999]);
    }

    public function test_emergencia_nao_tem_dono()
    {
        $exame = $this->exame(self::OUTRO_CLIENTE);
        $exame->emergencia = 2;

        $this->assertSame([], $this->donos($this->regras(), $exame));
        $this->assertPodem(self::MEDICOS, $exame);
    }

    public function test_emergencia_respeita_o_maximo_do_dia()
    {
        $exame = $this->exame(self::OUTRO_CLIENTE);
        $exame->emergencia = 2;

        $this->assertPodem([self::FERNANDO, self::FLAVIUS, self::ANA], $exame, [self::LUIZ => 3]);
    }

    public function test_exclusao_geral_barra_o_medico_em_qualquer_cliente()
    {
        $regras = array_merge($this->regras(), [
            $this->regra(self::ANA, 0, 'EXCLUSAO'),
        ]);

        foreach ([self::CLIENTE_X, self::CLIENTE_Y, self::CLIENTE_Z, self::OUTRO_CLIENTE] as $cliente) {
            $this->assertFalse($this->podeLaudar(self::ANA, $this->exame($cliente), $regras));
        }
    }

    /**
     * Espelha ResolvedorDeRegras.podeReceber (Java) mais o bloqueio por reserva
     * máxima do Despachante: no máximo não recebe; emergência não tem dono;
     * excluído não recebe; com dono, só o dono; sem dono, qualquer um.
     */
    private function podeLaudar($medicoId, $exame, $regras, $laudos = [], $maximas = [self::LUIZ => 3])
    {
        $service = new DespachoRegraService();

        if ($this->noMaximo($service, $medicoId, $laudos, $maximas)) return false;
        if ((int) $exame->emergencia === 2) return true;
        if ($this->estaExcluido($regras, $medicoId, $exame)) return false;

        $donos = $this->donos($regras, $exame, $laudos, $maximas);

        return !$donos || in_array($medicoId, $donos, true);
    }

    private function assertPodem($esperados, $exame, $laudos = [], $maximas = [self::LUIZ => 3])
    {
        $regras = $this->regras();
        $podem = [];
        foreach (self::MEDICOS as $medicoId) {
            if ($this->podeLaudar($medicoId, $exame, $regras, $laudos, $maximas)) $podem[] = $medicoId;
        }

        sort($esperados);
        sort($podem);
        $this->assertSame($esperados, $podem);
    }

    private function donos($regras, $exame, $laudos = [], $maximas = [self::LUIZ => 3])
    {
        $service = new DespachoRegraService();
        // sexta-feira, 10h
        $agora = mktime(10, 0, 0, 11, 27, 2026);

        return $service->getDonos($regras, $exame, $agora, function ($medicoId) use ($service, $laudos, $maximas) {
            return !$this->noMaximo($service, $medicoId, $laudos, $maximas);
        });
    }

    private function noMaximo($service, $medicoId, $laudos, $maximas)
    {
        return $service->isReservaMaximaAtingida($maximas[$medicoId] ?? null, $laudos[$medicoId] ?? 0);
    }

    private function estaExcluido($regras, $medicoId, $exame)
    {
        foreach ($regras as $regra) {
            if ($regra->tipo !== 'EXCLUSAO' || $regra->medico_id !== $medicoId) continue;
            if ((int) $regra->cliente_id === 0 || (int) $regra->cliente_id === (int) $exame->cliente_id) return true;
        }
        return false;
    }

    private function regras()
    {
        return [
            $this->regra(self::LUIZ, 0),
            $this->regra(self::LUIZ, self::CLIENTE_Z, 'EXCLUSAO'),
            $this->regra(self::FERNANDO, self::CLIENTE_X),
            $this->regra(self::FERNANDO, self::CLIENTE_Y, 'EXCLUSAO'),
            $this->regra(self::FLAVIUS, self::CLIENTE_Z),
        ];
    }

    private function regra($medicoId, $clienteId, $tipo = 'EXCLUSIVIDADE')
    {
        return (object) [
            'tipo' => $tipo,
            'empresa_id' => 500,
            'medico_id' => $medicoId,
            'tipo_exame_id' => self::ECG,
            'cliente_id' => $clienteId,
            'incompleto' => 0,
            'dias' => 'DOM,SEG,TER,QUA,QUI,SEX,SAB',
            'hora_inicial' => '00:00:00',
            'hora_final' => '23:59:00',
        ];
    }

    private function exame($clienteId)
    {
        return (object) [
            'id' => 1,
            'empresa_id' => 500,
            'exame_id' => self::ECG,
            'cliente_id' => $clienteId,
            'emergencia' => 0,
            'arquivo_exame' => null,
            'arquivo_imagem' => null,
        ];
    }
}
