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
 * Reenvio em lote de um diário já recebido (integrador_ava, comando reenvia_diarios).
 *
 * O reenvio traz os dados do momento em que o SUAP enviou o diário, que podem ser mais antigos que os trazidos
 * pelo login do usuário (auth_suap). Por isso o perfil só é atualizado quando a sincronização é mais recente que
 * o último login. A matrícula no curso segue sendo processada normalmente.
 *
 * @package    local_suap
 * @copyright  2026 Kelson da Costa Medeiros
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class reenvio {
    /** Usuário ainda não existe no Moodle: é criado. */
    const NOVO = 'novo';
    /** Usuário nunca fez login: o perfil é atualizado. */
    const NUNCA_LOGOU = 'nunca_logou';
    /** A sincronização é mais recente que o último login: o perfil é atualizado. */
    const SINCRONIZACAO_MAIS_RECENTE = 'sincronizacao_mais_recente';
    /** O último login é mais recente que a sincronização: o perfil é mantido. */
    const LOGIN_MAIS_RECENTE = 'login_mais_recente';

    /**
     * Cria o reenvio.
     *
     * @param int $sincronizadoem Quando o SUAP enviou o diário (timestamp Unix).
     * @param bool $simulacao Só classifica, sem gravar nada.
     */
    public function __construct(
        /** @var int Quando o SUAP enviou o diário (timestamp Unix). */
        public readonly int $sincronizadoem,
        /** @var bool Só classifica, sem gravar nada. */
        public readonly bool $simulacao
    ) {
    }

    /**
     * Lê o bloco "reenvio" do JSON recebido.
     *
     * @param object $json JSON do diário.
     * @return reenvio|null Nulo quando não é um reenvio (sincronização comum).
     * @throws \moodle_exception Quando o bloco existe, mas a data é inválida.
     */
    public static function from_json(object $json): ?self {
        if (!isset($json->reenvio) || !is_object($json->reenvio)) {
            return null;
        }
        $quando = strtotime((string) ($json->reenvio->sincronizado_em ?? ''));
        if ($quando === false) {
            throw new \moodle_exception('reenvio_data_invalida', 'local_suap');
        }
        return new self($quando, !empty($json->reenvio->simulacao));
    }

    /**
     * Decide o que fazer com o perfil de um usuário.
     *
     * @param object|null $user Registro do usuário no Moodle (com lastlogin) ou nulo se ainda não existe.
     * @return string Uma das constantes desta classe.
     */
    public function classificar(?object $user): string {
        if (!$user) {
            return self::NOVO;
        }
        $ultimologin = (int) max($user->lastlogin ?? 0, $user->currentlogin ?? 0);
        if ($ultimologin === 0) {
            return self::NUNCA_LOGOU;
        }
        return $ultimologin < $this->sincronizadoem ? self::SINCRONIZACAO_MAIS_RECENTE : self::LOGIN_MAIS_RECENTE;
    }

    /**
     * Se o perfil deve ser atualizado.
     *
     * @param string $motivo Resultado de {@see classificar()}.
     * @return bool
     */
    public static function atualiza_perfil(string $motivo): bool {
        return $motivo !== self::LOGIN_MAIS_RECENTE;
    }
}
