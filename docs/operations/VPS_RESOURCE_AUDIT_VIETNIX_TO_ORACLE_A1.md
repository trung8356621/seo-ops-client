# BÁO CÁO KIỂM TOÁN TÀI NGUYÊN VPS HIỆN TẠI (VIETNIX) & ĐÁNH GIÁ CHUYỂN ĐỔI ORACLE CLOUD ALWAYS FREE A1

- **Đối tượng kiểm toán:** VPS `seo-ops-test-yoeb` (`221.132.16.15`)
- **Thời điểm đo trực tiếp:** `2026-12-15T09:37:23+07:00`
- **Thời gian uptime tại thời điểm đo:** `9 ngày 51 phút` (khởi động từ `2026-12-06 08:45:50 +07`)
- **Phạm vi & nguyên tắc:** Chỉ đọc dữ liệu, không chỉnh sửa cấu hình, không restart dịch vụ, không cài thêm agent, không xuất thông tin bí mật (`.env`, mật khẩu, token).

---

## 1. Executive Summary

Hệ thống hiện tại đang vận hành trên một VPS KVM cấu hình **2 vCPU (`AMD EPYC 7773X`, x86_64), 3.82 GiB RAM (3,915 MiB), 2 GiB Swap và 40 GB ổ đĩa ảo** (đã dùng 16 GB / 38 GB phân vùng root, chiếm 42%). Toàn bộ stack sản xuất và staging—bao gồm Laravel (`seo-ops-client`) cùng 6 cron queue workers, PostgreSQL 16 + `pgvector 0.8.7`, Semantic API/Worker (Python + ONNX Runtime), Chợ Link (Node.js API + Next.js Web), `ops-server` (Next.js), `keepalive-gateway` (Node.js), Redis, Nginx và 2 container Docker WordPress + MySQL 8.4 (`aozoom-staging`)—đang chạy chung trên một máy chủ này.

**Kết luận chính:**
1. **RAM là nút thắt lớn nhất hiện nay:** Dù ở thời điểm đo RAM khả dụng còn `1,880 MiB`, hệ thống đang phải dùng tới **`858.8 MiB` Swap** (peak `969.7 MiB`), và tổng bộ nhớ cgroup `system.slice` đã từng chạm đỉnh **`3,436.4 MiB`** (~88% RAM vật lý). Nhiều dịch vụ bị giới hạn `MemoryMax` (512–768 MiB) và đẩy dữ liệu sang Swap (`semantic-api` 525.9 MiB swap, `aozoom-staging-db-1` 160.7 MiB swap).
2. **CPU và Disk I/O hiện không nghẽn trên tải trung bình:** Trung bình 9 ngày qua CPU chỉ sử dụng **~14.4%** (`%user 10.46%`, `%system 3.94%`, `%steal 0.26%`, `%idle 85.28%`), độ trễ đọc/ghi đĩa rất thấp (`0.35–0.38 ms`). Tuy nhiên không có dữ liệu lịch sử theo giờ (`sar`/`vnstat` trống) nên chưa đo được mức CPU peak ngắn hạn theo từng khung giờ.
3. **Khả năng chuyển sang Oracle Cloud Always Free A1 (2 OCPU ARM64, 12 GB RAM, 50 GB Boot Volume / tối đa 200 GB):**
   - **Về RAM (12 GB):** **Hoàn toàn dư sức** (tăng gấp ~3 lần so với 3.82 GiB hiện tại), giải quyết triệt để tình trạng tràn RAM phải dùng Swap.
   - **Về CPU (2 OCPU ARM64):** Đủ cho tải trung bình hiện tại (~14.4% trên 2 vCPU x86_64), nhưng cần benchmark hiệu năng đơn luồng trên ARM64 (Ampere Altra) đối với `semantic-api` (`onnxruntime`), Next.js SSR và PHP-FPM.
   - **Về tương thích kiến trúc:** Bắt buộc kiểm tra và build/cài lại cho `aarch64` đối với môi trường Python (`onnxruntime`, `scipy`, `numpy`), PostgreSQL 16 + `pgvector` (phải migrate bằng dump/restore logical, không copy binary data directory), và các native modules trong Node.js / Docker.

---

## 2. Bảng cấu hình VPS thực tế

> **Lưu ý phân biệt gói mua Vietnix vs tài nguyên thực tế cấp phát:** Không có thông tin hợp đồng/hóa đơn gói Vietnix trong workspace để đối chiếu tên gói thương mại. Bảng dưới đây ghi nhận **tài nguyên thực tế hệ điều hành & hypervisor nhìn thấy** tại thời điểm kiểm toán.

| Hạng mục | Giá trị thực tế VPS được cấp | Ghi chú / Chi tiết kỹ thuật |
|---|---|---|
| **Hypervisor / Ảo hóa** | `KVM` (`QEMU Standard PC i440FX + PIIX`) | MAC prefix `bc:24:11` (Proxmox/QEMU) |
| **CPU Model** | `AMD EPYC 7773X 64-Core Processor` | Kiến trúc `x86_64`, BIOS `2.0GHz`, L3 cache `32 MiB x 2` |
| **Số vCPU thực tế** | `2 vCPU` (1 socket, 2 cores, 1 thread/core) | Online CPUs: `0,1` |
| **Tổng RAM (MemTotal)** | `3,915 MiB` (`4,009,880 kB` ≈ `3.82 GiB`) | Gói thương mại tương đương mức 4 GB RAM |
| **RAM khả dụng tại thời điểm đo** | `1,880 MiB` (`1,925,380 kB`) | `Used: 2,035 MiB`, `Buff/Cache: 1,898 MiB`, `Shared: 402 MiB` |
| **Swap** | `2,047 MiB` (`2,097,148 kB` ≈ `2.0 GiB`) | File `/swapfile`, độ ưu tiên `-2` |
| **Tổng dung lượng Disk** | `40 GB` (`vda` virtio) | Phân vùng root `/dev/vda1` (`ext4`): `38G` tổng, `16G` đã dùng (`42%`), `22G` trống |
| **Disk Type** | Ổ ảo `virtio` (KVM) | Kernel báo `ROTA=1` (cờ mặc định virtio), nhưng `r_await=0.38ms`, `w_await=0.35ms` cho thấy hạ tầng lưu trữ thực tế là **SSD/NVMe** |
| **OS & Kernel** | `Ubuntu 24.04.5 LTS (Noble Numbat)` | Kernel `6.8.0-88-generic #89-Ubuntu SMP PREEMPT_DYNAMIC x86_64` |
| **Uptime** | `9 ngày 51 phút` | Khởi động gần nhất: `2026-12-06 08:45:50 +07` |
| **Network Interface** | `eth0` (`221.132.16.15/24`) | Kèm `lo`, Docker bridge `br-49a0cca54ecc` (`172.29.246.1/28`), 2 `veth*`. `ethtool` báo `Speed: Unknown!`, `tc qdisc` dùng `fq_codel` (không thấy rule giới hạn băng thông trong OS) |

---

## 3. Bảng mức sử dụng tài nguyên

> **Giới hạn dữ liệu lịch sử:** Công cụ `sysstat` (`/usr/bin/sar`) đã cài nhưng `/var/log/sysstat/` **không có file dữ liệu**; `vnstat` **chưa được cài đặt**. Do đó không có chuỗi lịch sử 7–30 ngày theo giờ. Số liệu dưới đây kết hợp **giá trị đo tại thời điểm kiểm toán (`2026-12-15T09:37+07:00`)** và **thống kê tích lũy trong 9 ngày uptime** từ kernel (`iostat`, `/proc/pressure`, `ip -s link`, cgroup v2 `memory.peak`).

| Tài nguyên | Tại thời điểm đo (`09:37 +07`) | Trung bình / Tích lũy 9 ngày uptime | Peak ghi nhận (9 ngày) | Ghi chú |
|---|---|---|---|---|
| **CPU Usage** | Load avg: `0.79 (1m)`, `0.60 (5m)`, `0.44 (15m)`<br>`vmstat`: `0–10% user`, `0–4% sys`, `85–100% idle` | `%user 10.46%`, `%system 3.94%`, `%iowait 0.05%`, `%steal 0.26%`, **`%idle 85.28%`** | Chưa có lịch sử CPU peak theo giờ | PSI CPU `some avg300=10.22%`, tổng `45,413s` tích lũy (~5.8% thời gian chờ CPU) |
| **RAM Usage** | Used `2,035 MiB` (52.0%)<br>Available `1,880 MiB` (48.0%) | `system.slice` hiện tại `2,785.5 MB` (gồm cache cgroup) | `system.slice` **`memory.peak = 3,436.4 MB`** (~87.8% RAM vật lý) | `Committed_AS = 4,328,156 kB` > `CommitLimit = 4,102,088 kB` (overcommit) |
| **Swap Usage** | `858.8 MiB` / `2,047 MiB` (42.0%) | PSI memory `some=24.2s`, `full=17.9s` | `system.slice` **`swap.peak = 969.7 MB`** | `vmstat`: `si=0`, `so=0–3` (tại thời điểm đo ít thrashing) |
| **OOM Kill** | 0 | 0 ghi nhận trong journald từ `2026-12-14 03:25` | Không xác định trước `2026-12-14` | Journald chỉ lưu từ `2026-12-14 03:25`; `syslog` không có dòng OOM |
| **Disk Usage** | `/` (`ext4`): `16G / 38G` (`42%`)<br>`/boot`: `208M / 881M` (`26%`)<br>`/boot/efi`: `6.2M / 105M` (`6%`) | — | — | Còn trống `22G` trên `/` |
| **Disk I/O & IOPS** | `0–1 w/s` (`4 kB/s`), `%util 0.0–0.4%` | `r/s 1.08` (`29.26 kB/s`, `r_await 0.38 ms`)<br>`w/s 7.20` (`113.68 kB/s`, `w_await 0.35 ms`)<br>`%util 0.15%` | Không có lịch sử IOPS peak | PSI I/O rất thấp (`full=448s` / 9 ngày). Không có nghẽn I/O |
| **Network (`eth0`)** | RX/TX ổn định, `0 errors`, `115 dropped` RX | RX tích lũy: **`15.77 GB`** (`12.74M` packets)<br>TX tích lũy: **`6.75 GB`** (`6.45M` packets) | Không có thống kê lưu lượng tháng (`vnstat` chưa cài) | Trung bình ~1.75 GB/ngày RX, ~0.75 GB/ngày TX (~75 GB/tháng nếu giữ nhịp 9 ngày qua) |

---

## 4. Bảng phân tích từng dịch vụ

| Dịch vụ / Thành phần | Số process / container | Trạng thái | CPU (% tại thời điểm đo) | RAM hiện tại (RSS / Cgroup) | RAM Peak (Cgroup 9 ngày) | Swap hiện tại (Peak) | Disk ước tính | Có thể giảm tài nguyên? |
|---|---|---|---|---|---|---|---|---|
| **Semantic API** (`semantic-api.service` - Python/Uvicorn `:8088`) | 1 process (13 threads) | Active (`2d 11h`) | `0.2%` | RSS `601.3 MB` / Cgroup `611.8 MB` | **`768.0 MB`** (chạm `MemoryMax`) | `525.9 MB` (`528.5 MB`) | `/www/seo-ops-semantic`: `420 MB` | Có thể giữ nguyên trên 12 GB RAM; hiện đang bị ép swap do `MemoryMax=768M` |
| **Semantic Worker** (`semantic-worker.service` - Python `keyword_grouping`) | 1 process (3 threads) | Active (`9d`, `NRestarts=2`) | `0.4%` | RSS `16.8 MB` / Cgroup `7.7 MB` | **`768.0 MB`** (chạm `MemoryMax`) | `48.2 MB` (**`702.4 MB`**) | Chung thư mục trên | Không nên giảm; cần tăng `MemoryMax` khi lên 12 GB RAM |
| **Laravel / SEO-OPS Web** (`php8.3-fpm.service`) | 1 master + 3 workers (`max_children=5`) | Active (`8d 22h`) | `0.1–0.6%` / worker | RSS ~`390 MB` / Cgroup `224.9 MB` | **`557.1 MB`** | `0.0 MB` | `/www/wwwroot/seo-ops-client`: `2.7 GB` | Có thể giữ `max_children=5`; nếu ít tải có thể hạ `min_spare_servers` |
| **Laravel Queue & Scheduler** (`cron.service` - 6 job cron/phút) | 6 lock queues + `schedule:run` | Active | Biến thiên theo job | Cgroup `211.8 MB` | **`933.9 MB`** | `0.1 MB` | Logs `121 MB` | Có thể tách/giãn hoặc gộp queue ít ưu tiên nếu cần tiết kiệm RAM |
| **PostgreSQL 16 + pgvector** (`postgresql@16-main.service`, `:5432`) | 1 master + 5 bg/backend | Active (`9d`) | `0.1%` | Cgroup `666.5 MB` (RSS ~`472 MB`) | **`913.8 MB`** | `8.3 MB` (`14.0 MB`) | `/var/lib/postgresql`: `784 MB` | **Không tự ý hạ cấu hình DB** (`shared_buffers=128MB` đã rất tiết kiệm) |
| **Chợ Link API** (`pbn-cholink-api.service` - Node.js `:7100`) | 1 process (11 threads) | Active (`1d 7h`) | `0.0%` | RSS `251.7 MB` / Cgroup `203.6 MB` | `213.3 MB` | `0.6 MB` | `/www/wwwroot/cholinktonghop.com`: `1.1 GB` | Ổn định (`MemoryMax=512M`), khó giảm nhiều với Node.js |
| **Chợ Link Web** (`pbn-cholink-web.service` - Next.js 16.2 `:3100`) | 1 process (11 threads) | Active (`1d 7h`) | `0.1%` | RSS `163.6 MB` / Cgroup `112.3 MB` | `153.2 MB` | `0.0 MB` | Chung thư mục trên | Ổn định (`MemoryMax=512M`) |
| **OPS-Server** (`ops-server.service` - Next.js 16.4 `:3002`) | 1 process (11 threads) | Active (`9d`, **`NRestarts=61`**) | `0.0%` | RSS `45.7 MB` / Cgroup `33.2 MB` | `75.0 MB` | `51.8 MB` (`53.9 MB`) | `/www/ops-server`: `720 MB` | Nhẹ, nhưng cần kiểm tra nguyên nhân `NRestarts=61` |
| **Keepalive Gateway** (`keepalive-gateway.service` - Node.js `:3015`) | 1 process (7 threads) | Active (`9d`) | `0.0%` | RSS `25.2 MB` / Cgroup `10.3 MB` | `20.2 MB` | `12.4 MB` (`13.4 MB`) | `/www/wwwroot/seo-ops-addons`: `65 MB` | Đã rất nhẹ (`MemoryMax=256M`) |
| **Docker: WordPress Staging** (`aozoom-staging-wordpress-1`) | 1 container (Apache + PHP 8.3) | Up `40h` | `0.01%` | `136 MiB` / `512 MiB` (Cgroup `172.3 MB`) | `343.1 MB` | `9.6 MB` | Images Docker tổng `2.264 GB` | **Có thể tắt/tách** vì là môi trường staging |
| **Docker: MySQL 8.4 Staging** (`aozoom-staging-db-1`) | 1 container (`mysqld`) | Up `41h` (healthy) | `0.46%` | `73.2 MiB` / `512 MiB` (Cgroup `78.2 MB`) | `254.6 MB` | **`160.7 MB`** | Volume `243.5 MB` | **Có thể tắt/tách** (đang bật `--innodb-buffer-pool-size=128M`) |
| **Docker Engine & Containerd** (`dockerd` + `containerd`) | 2 services + 2 shims | Active (`1d 16h`) | `0.3%` | RSS ~`103 MB` / Cgroup `167.7 MB` | `containerd` **`1,530.1 MB`** | `9.9 MB` | `/var/lib/docker`: `1.8 GB` | Nếu bỏ staging khỏi máy này sẽ tiết kiệm ~400–600 MB RAM + 2 GB disk |
| **Nginx** (`nginx.service`, `:80`, `:443`) | 1 master + 2 workers | Active (`9d`) | `0.0%` | RSS `28.9 MB` / Cgroup `38.7 MB` | `308.0 MB` | `10.6 MB` | — | Đã rất nhẹ |
| **Redis** (`redis-server.service`, `:6379`) | 1 process | Active (`9d`) | `0.2%` | RSS `10.1 MB` / Cgroup `2.5 MB` (`1.09M` data) | `5.9 MB` | `2.1 MB` | — | Đã rất nhẹ |
| **Fail2ban** (`fail2ban.service`) | 1 process | Active (`9d`) | `0.1%` | RSS `41.0 MB` / Cgroup `25.2 MB` | `34.0 MB` | `1.8 MB` | — | Cần giữ cho bảo mật SSH/HTTP |

---

## 5. Peak usage và lịch sử OOM

- **Tình trạng thiếu RAM thực tế:** Tổng bộ nhớ `system.slice` đạt đỉnh **`3,436.4 MB`** trên tổng `3,915 MiB` RAM vật lý, đồng thời Swap đạt đỉnh **`969.7 MB`**. Tổng bộ nhớ ảo cam kết (`Committed_AS = 4.13 GiB`) vượt ngưỡng `CommitLimit` (`3.91 GiB`).
- **Các tiến trình chạm trần bộ nhớ / Swap nặng:**
  - `semantic-api.service`: `peak = 768.0 MB` (bằng đúng `MemoryMax=768 MiB`) + `swap = 528.5 MB`.
  - `semantic-worker.service`: `peak = 768.0 MB` (bằng đúng `MemoryMax=768 MiB`) + `swap.peak = 702.4 MB`, đã từng khởi động lại **`NRestarts=2`**.
  - `cron.service` (Laravel queue workers): `peak = 933.9 MB` khi nhiều queue worker (`automation`, `seo`, `seo-content-run` giới hạn `--memory=512`) chạy song song.
  - `containerd.service`: `peak = 1,530.1 MB` (xảy ra khi kéo/giải nén image Docker hoặc khởi tạo container).
  - `ops-server.service`: ghi nhận **`NRestarts=61`** (cần kiểm tra log ứng dụng để phân biệt restart do deploy hay crash/memory limit).
- **Lịch sử OOM Kill:** Trong log kernel (`journalctl -k` từ `2026-12-14 03:25`) và `/var/log/syslog` không ghi nhận sự kiện `Out of memory` / `oom-killer` nào. Lý do hệ thống không bị OOM kill hàng loạt là nhờ có `2 GB Swap` và `MemoryMax` trên từng unit systemd hấp thụ phần tràn bộ nhớ.

---

## 6. Dung lượng database và dữ liệu

### PostgreSQL 16.16 (`/var/lib/postgresql`: `784 MB`)
Cấu hình hiện tại: `shared_buffers = 128MB`, `work_mem = 4MB`, `maintenance_work_mem = 64MB`, `effective_cache_size = 4GB`, `max_connections = 100`.

| Database | Dung lượng | Ghi chú |
|---|---|---|
| `seo_ops_seo` | `474 MB` | Database chính lớn nhất |
| `seo_ops_core` | `84 MB` | Core SEO-OPS |
| `semantic` | `69 MB` | Cài `pgvector 0.8.7` (`semantic_embeddings`: `51 MB`) |
| `pbn_cholinktonghop` | `17 MB` | Chợ Link |
| `seo_ops_social` | `13 MB` | Social automation |
| `ops_server` | `12 MB` | OPS Server |
| `seo_ops_seeding` | `8,735 kB` | Seeding |
| Hệ thống (`template1`, `postgres`, `template0`) | ~`22.6 MB` | — |

### MySQL 8.4 (Docker `aozoom-staging-db-1`)
- Volume Docker gắn cho database (`docker system df -v`): **`243.5 MB`** (không truy vấn chi tiết từng bảng vì `mysql` client yêu cầu thông tin xác thực trong container).

### Thư mục mã nguồn, lưu trữ & cache trên đĩa (`16 GB` đã dùng / `38 GB`)
- `/www/wwwroot/seo-ops-client`: **`2.7 GB`** (trong đó `storage/app`: `2.2 GB`, `storage/logs`: `121 MB`)
- `/root`: **`2.4 GB`** (gồm `/root/.local` `1.9 GB`, `/root/.npm` `863 MB`, `/root/.cache` `427 MB`, `/root/backups` `483 MB`, `/root/seo-ops-backups` `67 MB`)
- `/var/lib/docker`: **`1.8 GB`** (Docker images `2.264 GB` danh nghĩa, volume `243.5 MB`)
- `/www/wwwroot/cholinktonghop.com`: **`1.1 GB`**
- `/www/ops-server`: **`720 MB`**
- `/www/seo-ops-semantic`: **`420 MB`**
- `/www/wwwroot/seo-ops-addons`: **`65 MB`**
- `/var/log`: **`64 MB`**, `/tmp`: **`42 MB`**
- `/swapfile`: **`2.0 GB`** (chiếm dung lượng trong phân vùng `/`)

---

## 7. Đánh giá khả năng chuyển Oracle A1

Đối chiếu với cấu hình **Oracle Cloud Always Free Ampere A1: 2 OCPU ARM64, 12 GB RAM, 50 GB Boot Volume (tổng miễn phí tối đa 200 GB Block/Boot storage)**:

1. **Có đủ sức chạy toàn bộ workload hiện tại không?**
   - **RAM (12 GB):** **Đủ và dư giả.** Tổng RAM peak của toàn bộ hệ thống hiện tại (~3.44 GB RAM + ~0.97 GB Swap ≈ 4.4 GB) chỉ chiếm khoảng **37% của 12 GB RAM**. Khi lên 12 GB, toàn bộ workload có thể nằm hoàn toàn trên RAM vật lý mà không cần đẩy sang Swap.
   - **CPU (2 OCPU ARM64):** **Đủ cho tải trung bình**, vì mức dùng CPU trung bình 9 ngày qua chỉ ~14.4% trên 2 vCPU x86_64. Tuy nhiên, mỗi OCPU ARM64 (Ampere Altra Neoverse N1) có hiệu năng đơn luồng thấp hơn nhân AMD EPYC 7773X (Zen 3), nên các tác vụ nặng đơn luồng (chạy embedding/ONNX ở `semantic-api`/`worker`, build Next.js, PHP job nặng) có thể chậm hơn ở thời điểm peak.

2. **Có cần tách dịch vụ không?**
   - **Không bắt buộc tách** để chạy ổn định trên 12 GB RAM.
   - Tuy nhiên, nếu muốn giảm nhiễu tài nguyên CPU và giữ môi trường production sạch sẽ, **nên cân nhắc tắt hoặc tách `aozoom-staging` (WordPress + MySQL Docker)** khi không sử dụng, giúp giảm ~2 GB dung lượng đĩa và tránh containerd/MySQL chiếm CPU khi staging chạy tác vụ.

3. **Có cần giảm số worker hoặc giới hạn RAM database không?**
   - **Không hạ cấu hình PostgreSQL:** `shared_buffers=128MB` hiện tại đã ở mức rất thấp; trên máy 12 GB RAM không cần (và không nên) hạ thêm.
   - **Queue workers & Semantic:** Không cần giảm số lượng queue worker khi lên 12 GB RAM. Ngược lại, nên xem xét nới `MemoryMax` cho `semantic-api` và `semantic-worker` (từ `768 MiB` lên `1.5–2 GiB` sau khi kiểm tra thực tế trên Oracle A1) để tránh bị ép swap như hiện nay.

4. **Các thành phần cần kiểm tra tương thích ARM64 (`aarch64`):**
   - **Python Semantic (`seo-ops-semantic`):** Đang dùng `onnxruntime 1.32.0`, `numpy 2.2.5`, `scipy 1.15.2`, `psycopg-binary 3.2.6` trên Python 3.12. Cần tạo lại `.venv` trên `aarch64`, kiểm tra cài đặt wheel ARM64 và **đo thử tốc độ inference model** trên CPU Ampere Altra.
   - **PostgreSQL 16 + `pgvector 0.8.7`:** Dữ liệu nhị phân của PostgreSQL **không tương thích giữa `x86_64` và `aarch64`**. Bắt buộc cài mới PostgreSQL 16 + `pgvector` bản `arm64` và di chuyển bằng `pg_dump` / `pg_restore` (logical migration).
   - **Node.js 22 (`pbn-cholink-*`, `ops-server`, `keepalive-gateway`) & PHP 8.3:** Kiểm tra lại `package.json` / `node_modules` xem có native addon biên dịch cho `x64` hay không (cần `npm ci` / `pnpm install` lại trên ARM64).
   - **Docker (`aozoom-staging`):** Image `wordpress:php8.3-apache` và `mysql:8.4` đều hỗ trợ `linux/arm64`, nhưng cần kiểm tra nếu có PHP extension hoặc binary bên thứ ba trong container.

5. **Dung lượng disk tối thiểu nên dành cho OS, database, logs và backup:**
   - Hiện tại hệ thống đã dùng `16 GB` (trong đó dữ liệu thực tế + app ~7.5 GB, Docker 1.8 GB, cache `/root` ~3.2 GB, OS + swap 3.5 GB).
   - Với **50 GB Boot Volume** mặc định của Oracle A1 là vừa đủ cho giai đoạn đầu nếu dọn/không mang theo cache cũ, nhưng để an toàn lâu dài (tăng trưởng `storage/app`, database `seo_ops_seo`, Docker images, và local backup):
     - **OS + Swap (2–4 GB) + Runtime:** `15–20 GB`
     - **Ứng dụng (`/www`) & Docker:** `15–20 GB`
     - **Database (`/var/lib/postgresql` + MySQL):** `10–15 GB` (dự phòng tăng trưởng `pgvector` và dữ liệu SEO)
     - **Logs & Backup tạm trước khi đẩy off-site:** `15–20 GB`
   - **Tổng khuyến nghị:** **Tối thiểu 80–100 GB** (tận dụng hạn mức miễn phí 200 GB của Oracle Always Free: 50 GB Boot Volume + gắn thêm 1 Block Volume 50–100 GB cho `/var/lib/postgresql`, `/www` hoặc backups).

6. **Rủi ro lớn nhất khi chuyển:**
   1. **Hiệu năng đơn luồng & tốc độ inference của `semantic-api`/`semantic-worker` trên ARM64** chậm hơn EPYC 7773X, dễ gây nghẽn hàng đợi nếu không benchmark trước.
   2. **Di chuyển PostgreSQL + `pgvector` khác kiến trúc (`x86_64` → `aarch64`):** Phải dump/restore toàn bộ 7 database và rebuild index vector (`HNSW`/`IVFFlat` nếu có), tốn thời gian downtime nếu không chuẩn bị quy trình cắt chuyển.
   3. **Lỗi ẩn từ `ops-server` (`NRestarts=61`) hoặc native dependencies** chưa được test trên `arm64`.
   4. **Rủi ro khóa/thu hồi tài nguyên miễn phí hoặc thay đổi IP** trên Oracle Always Free nếu chưa có phương án backup off-site và DNS TTL thấp.

---

## 8. Khuyến nghị cấu hình tối thiểu và mức dự phòng

- **Mục tiêu Oracle A1 (2 OCPU, 12 GB RAM, 80–100 GB tổng storage):** Phù hợp để gom toàn bộ stack hiện tại với điều kiện benchmark trước `seo-ops-semantic` trên ARM64.
- **Mức dự phòng vận hành khuyến nghị:**
  - Giữ **RAM trống khả dụng tối thiểu 30–40% (~4–5 GB)** cho page cache của PostgreSQL và đỉnh tải đồng thời của Laravel queue + Semantic Worker.
  - Giữ **Swap 2–4 GB** làm vùng đệm an toàn (không tắt hoàn toàn).
  - Duy trì **dung lượng trống ổ đĩa ≥ 35–40%** (tránh đầy khi log/backup tăng đột biến).
  - **Không** chạy build Docker hoặc `npm build` nặng ngay trên máy production cùng lúc với giờ cao điểm queue để tránh nghẽn 2 OCPU.

---

## 9. Các dữ liệu còn thiếu cần đo thêm

Để quyết định chuyển đổi có cơ sở định lượng đầy đủ hơn trước ngày migration, cần thu thập thêm các dữ liệu sau (có thể bật công cụ sẵn có hoặc theo dõi thêm ở phase chuẩn bị):

1. **Lịch sử CPU, RAM, I/O theo khung giờ 7–30 ngày:** Hiện `sysstat` đã cài nhưng chưa bật thu thập (`/var/log/sysstat/` trống) → cần bật hoặc ghi nhận peak CPU/RAM vào khung giờ chạy job SEO/content-run nặng nhất.
2. **Lưu lượng mạng theo tháng:** `vnstat` chưa được cài → hiện mới chỉ ước lượng từ counter `eth0` trong 9 ngày (~22.5 GB tổng RX+TX).
3. **Log nguyên nhân `ops-server` (`NRestarts=61`) và `semantic-worker` (`NRestarts=2`):** Cần kiểm tra log ứng dụng và mở rộng thời gian lưu `journald` (hiện chỉ giữ từ `2026-12-14 03:25`).
4. **Benchmark ARM64 thực tế:** Đo thời gian xử lý 1 batch embedding/grouping của `seo-ops-semantic` (`onnxruntime`) và thời gian SSR/API trên môi trường Oracle A1 thử nghiệm trước khi chuyển production.
5. **Dung lượng chi tiết từng bảng trong MySQL (`aozoom-staging-db-1`):** Chưa truy vấn được bên trong MySQL do yêu cầu xác thực.
