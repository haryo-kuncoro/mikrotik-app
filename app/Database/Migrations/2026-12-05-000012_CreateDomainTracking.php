<?php

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

/** Deteksi domain/situs yang diakses (pasif: DNS cache + NetFlow). */
class CreateDomainTracking extends Migration
{
    public function up(): void
    {
        $this->forge->addField([
            'router_id' => ['type' => 'INT', 'constraint' => 10, 'unsigned' => true],
            'ip'        => ['type' => 'VARCHAR', 'constraint' => 45],
            'domain'    => ['type' => 'VARCHAR', 'constraint' => 190],
            'last_seen' => ['type' => 'DATETIME', 'null' => true],
        ]);
        $this->forge->addKey(['router_id', 'ip'], true);
        $this->forge->addKey('last_seen');
        $this->forge->createTable('dns_ip_map', true);

        $this->forge->addField([
            'id'         => ['type' => 'INT', 'constraint' => 10, 'unsigned' => true, 'auto_increment' => true],
            'router_id'  => ['type' => 'INT', 'constraint' => 10, 'unsigned' => true],
            'day'        => ['type' => 'DATE'],
            'dev_key'    => ['type' => 'VARCHAR', 'constraint' => 64],
            'domain'     => ['type' => 'VARCHAR', 'constraint' => 190],
            'down_bytes' => ['type' => 'BIGINT', 'constraint' => 20, 'unsigned' => true, 'default' => 0],
            'up_bytes'   => ['type' => 'BIGINT', 'constraint' => 20, 'unsigned' => true, 'default' => 0],
            'flows'      => ['type' => 'INT', 'constraint' => 10, 'unsigned' => true, 'default' => 0],
        ]);
        $this->forge->addKey('id', true);
        $this->forge->addUniqueKey(['router_id', 'day', 'dev_key', 'domain']);
        $this->forge->addKey('day');
        $this->forge->createTable('device_domain_daily', true);

        $this->forge->addField([
            'id'         => ['type' => 'INT', 'constraint' => 10, 'unsigned' => true, 'auto_increment' => true],
            'pattern'    => ['type' => 'VARCHAR', 'constraint' => 190],
            'category'   => ['type' => 'VARCHAR', 'constraint' => 60],
            'created_at' => ['type' => 'DATETIME', 'null' => true],
        ]);
        $this->forge->addKey('id', true);
        $this->forge->addUniqueKey('pattern');
        $this->forge->createTable('domain_categories', true);

        $seed = [
            'Media Sosial'        => 'facebook.com fbcdn.net instagram.com cdninstagram.com twitter.com x.com twimg.com tiktok.com tiktokcdn.com tiktokv.com byteoversea.com linkedin.com pinterest.com reddit.com snapchat.com threads.net',
            'Video & Streaming'   => 'youtube.com googlevideo.com ytimg.com youtu.be netflix.com nflxvideo.net nflximg.net vidio.com viu.com disneyplus.com hotstar.com twitch.tv primevideo.com iflix.com',
            'Game'                => 'steampowered.com steamcontent.com steamstatic.com roblox.com rbxcdn.com garena.com garena.co moonton.com mobilelegends.com epicgames.com riotgames.com leagueoflegends.com pubgmobile.com battle.net blizzard.com supercell.com freefiremobile.com',
            'Musik'               => 'spotify.com scdn.co joox.com soundcloud.com deezer.com',
            'Belanja'             => 'shopee.co.id shopee.com shopeemobile.com tokopedia.com tokopedia.net lazada.co.id lazada.com bukalapak.com blibli.com olx.co.id',
            'Komunikasi'          => 'whatsapp.com whatsapp.net telegram.org t.me zoom.us zoom.com line.me line-apps.com discord.com discord.gg skype.com signal.org',
            'Pencarian & Web'     => 'google.com google.co.id gstatic.com googleapis.com bing.com yahoo.com duckduckgo.com wikipedia.org detik.com kompas.com cnnindonesia.com',
            'Pendidikan & Kerja'  => 'office.com office365.com live.com sharepoint.com canva.com github.com ruangguru.com zenius.net kemdikbud.go.id belajar.id',
            'Update & Sistem'     => 'windowsupdate.com microsoft.com windows.com apple.com icloud.com mzstatic.com play.googleapis.com android.com ubuntu.com mozilla.org mozilla.net',
            'Iklan & Pelacak'     => 'doubleclick.net googlesyndication.com googleadservices.com facebook.net adnxs.com scorecardresearch.com',
        ];
        $now = date('Y-m-d H:i:s');
        $rows = [];
        foreach ($seed as $cat => $list) {
            foreach (preg_split('/\s+/', $list) as $p) {
                if ($p === '' || str_contains($p, '/')) {
                    continue;
                }
                $rows[$p] = ['pattern' => $p, 'category' => $cat, 'created_at' => $now];
            }
        }
        $this->db->table('domain_categories')->insertBatch(array_values($rows));
    }

    public function down(): void
    {
        $this->forge->dropTable('domain_categories', true);
        $this->forge->dropTable('device_domain_daily', true);
        $this->forge->dropTable('dns_ip_map', true);
    }
}
