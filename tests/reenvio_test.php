<?php
// This file is part of Moodle - https://moodle.org/
//
// Moodle is free software: you can redistribute it and/or modify
// it under the terms of the GNU General Public License as published by
// the Free Software Foundation, either version 3 of the License, or
// (at your option) any later version.
//
// Moodle is distributed in the hope that it will be useful,
// but WITHOUT ANY WARRANTY; without even the implied warranty of
// MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the
// GNU General Public License for more details.
//
// You should have received a copy of the GNU General Public License
// along with Moodle.  If not, see <https://www.gnu.org/licenses/>.

namespace local_suap;

/**
 * Testes da regra de reenvio: o perfil só é atualizado se a sincronização for mais recente que o último login.
 *
 * @package    local_suap
 * @category   test
 * @copyright  2026 Kelson da Costa Medeiros
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \local_suap\reenvio
 */
final class reenvio_test extends \advanced_testcase {
    /** Data do envio do diário pelo SUAP usada nos testes. */
    const SINCRONIZADO_EM = '2026-12-01T10:00:00-03:00';

    public function test_sincronizacao_comum_nao_e_reenvio(): void {
        $this->assertNull(reenvio::from_json((object) ['diario' => (object) ['id' => 1]]));
        $this->assertNull(reenvio::from_json((object) ['reenvio' => 'texto']));
    }

    public function test_le_data_e_simulacao(): void {
        $reenvio = reenvio::from_json((object) ['reenvio' => (object) [
            'sincronizado_em' => self::SINCRONIZADO_EM,
            'simulacao' => true,
        ]]);
        $this->assertSame(strtotime(self::SINCRONIZADO_EM), $reenvio->sincronizadoem);
        $this->assertTrue($reenvio->simulacao);

        $real = reenvio::from_json((object) ['reenvio' => (object) ['sincronizado_em' => self::SINCRONIZADO_EM]]);
        $this->assertFalse($real->simulacao);
    }

    public function test_data_invalida_e_erro(): void {
        $this->expectException(\moodle_exception::class);
        reenvio::from_json((object) ['reenvio' => (object) ['sincronizado_em' => 'ontem à tarde']]);
    }

    public function test_classifica_os_usuarios(): void {
        $reenvio = new reenvio(strtotime(self::SINCRONIZADO_EM), false);
        $antes = strtotime('2026-11-20T08:00:00-03:00');
        $depois = strtotime('2026-12-05T08:00:00-03:00');

        $this->assertSame(reenvio::NOVO, $reenvio->classificar(null));
        $this->assertSame(reenvio::NUNCA_LOGOU, $reenvio->classificar((object) ['lastlogin' => 0, 'currentlogin' => 0]));
        $this->assertSame(
            reenvio::SINCRONIZACAO_MAIS_RECENTE,
            $reenvio->classificar((object) ['lastlogin' => $antes, 'currentlogin' => $antes])
        );
        $this->assertSame(
            reenvio::LOGIN_MAIS_RECENTE,
            $reenvio->classificar((object) ['lastlogin' => $antes, 'currentlogin' => $depois])
        );
        $this->assertSame(
            reenvio::LOGIN_MAIS_RECENTE,
            $reenvio->classificar((object) ['lastlogin' => $reenvio->sincronizadoem, 'currentlogin' => 0])
        );
    }

    public function test_so_o_login_mais_recente_mantem_o_perfil(): void {
        $this->assertTrue(reenvio::atualiza_perfil(reenvio::NOVO));
        $this->assertTrue(reenvio::atualiza_perfil(reenvio::NUNCA_LOGOU));
        $this->assertTrue(reenvio::atualiza_perfil(reenvio::SINCRONIZACAO_MAIS_RECENTE));
        $this->assertFalse(reenvio::atualiza_perfil(reenvio::LOGIN_MAIS_RECENTE));
    }

    public function test_usuario_real_do_banco(): void {
        $this->resetAfterTest();
        $user = $this->getDataGenerator()->create_user(['lastlogin' => 0, 'currentlogin' => 0]);
        $reenvio = new reenvio(strtotime(self::SINCRONIZADO_EM), false);
        global $DB;
        $registro = $DB->get_record('user', ['id' => $user->id], 'id, lastlogin, currentlogin');
        $this->assertSame(reenvio::NUNCA_LOGOU, $reenvio->classificar($registro));
    }
}
