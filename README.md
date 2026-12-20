# Hotel Booking Cancellation: a Reproducible DevOps and Research Capstone

Individual capstone, DevOps Semester VII, Air University Islamabad.
Soha Rafiq (232032), BSSE-VII-B. GitHub: soharafiq05-rgb

## 1. Research contribution and dataset
Hotel cancellations are predicted with XGBoost on the public Hotel Booking Demand dataset
(119,390 bookings, City and Resort hotel). The study reproduces the out-of-time protocol of
Fariha & Rahaman (2026) (XGBoost AUC 0.842 / 0.851 against their 0.840 / 0.849) and adds
(1) a booking-level value rule that flags a booking when `p * c_miss > (1-p) * K`, which beat a constant
threshold in 24 of 24 cost settings, and (2) rolling monthly isotonic recalibration, which cut the Resort
hotel's probability bias from -16.3% to -2.9%.
This repository holds the experiments (`paper/analysis/`) and a web application that applies contribution (1)
to individual bookings: a web app, a PHP API, an inference service, CI/CD, containers, cloud deployment and
configuration management.

The deployed model is a demonstration: one XGBoost classifier trained on a random split with all 28 recorded
fields. The AUC values above come from the out-of-time experiments, not from this model.
Data: see [dataset/DATA_DICTIONARY.md](dataset/DATA_DICTIONARY.md).

## 2. Architecture
```
Browser -> Angular (nginx :4200) -> PHP 8.3 API (Apache :8080) -> Flask + XGBoost (internal :5000)
                                          |
                                       SQLite (volume)           all on Docker network "appnet"
```
| Folder | Content |
|---|---|
| `backend-php/` | PHP REST gateway: auth, catalogue, prediction history; PHPUnit, PHPStan |
| `ml-service/` | Flask inference service for the trained model |
| `frontend/` | Angular app: login, register, catalogue, detail, predict, history |
| `dataset/` | sample CSV, data dictionary, preprocessing script |
| `ansible/` | `inventory.ini`, `install_monitoring.yml` |
| `.github/workflows/` | `backend-ci.yml`, `frontend-ci.yml`, `integration-e2e.yml` |
| `tests/e2e/e2e.sh` | 23 end-to-end checks |
| `paper/` | LaTeX source and `Journal_Manuscript.pdf` |

API: `POST /api/register`, `POST /api/login`, `GET /api/records`, `GET /api/records/{id}`,
`POST /api/records/{id}/predict`, `POST /api/predict`, `GET /api/predictions`, `GET /api/health`.

**Value-aware rule in the app** (`backend-php/src/ValueRule.php`): for every prediction the API also returns a decision.
It acts when `P(cancel) > K / (K + r * ADR * nights)`, and shows what one constant threshold for the hotel would do.
Set `VALUE_RULE_R` and `VALUE_RULE_K` in `.env`.

## 3. Run locally
Needs Git, Docker Desktop and the trained model at `ml-service/models/model_bundle.joblib`.
```bash
git clone https://github.com/soharafiq05-rgb/semester-research-devops.git
cd semester-research-devops
cp .env.example .env
docker compose up -d --build --wait
```
Open http://localhost:4200 (register, then log in). API health: http://localhost:8080/api/health.
Run the end-to-end checks (Git Bash or WSL on Windows): `tests/e2e/e2e.sh`. Stop: `docker compose down -v`.

Without Docker: `cd backend-php && composer install && composer test`, `cd frontend && npm ci && npx ng test --no-watch`,
`cd ml-service && pip install -r requirements-dev.txt && pytest`.

## 4. Docker
Each service has a multi-stage `Dockerfile` and `.dockerignore`. Images are tagged `v1.0.0` and `latest`
(`hotel-php-api`, `hotel-ml-service`, `hotel-frontend`). Settings come from `.env`; the frontend writes its
`config.json` at container start so one image works anywhere. Services have health checks and start in order.

## 5. CI/CD (GitHub Actions)
| Workflow | Runs when | Steps |
|---|---|---|
| Backend CI | `backend-php/**` changes | composer install, php -l, PHPStan, PHPUnit, archive |
| Frontend CI | `frontend/**` changes | npm ci, lint, unit tests, production build, archive |
| Integration and E2E | every push/PR to main, develop | model tests, compose up, E2E, **deploy needs this** |

Branches: `main` (release), `develop` (integration), `feature/*` (work).

![Backend CI](docs/screenshots/backend-ci.png)
![Frontend CI](docs/screenshots/frontend-ci.png)
![Integration and E2E](docs/screenshots/integration-e2e.png)

## 6. AWS EC2 deployment
| Item | Value |
|---|---|
| Instance | _fill in: type (t3.small), Ubuntu 24.04, region, 20 GB gp3_ |
| Public IP / DNS | _fill in_ |
| Live URL | http://_EC2-IP_:4200 |

Security Group (least privilege):
| Port | Source | Why |
|---|---|---|
| 22 | my IP only | SSH |
| 4200 | 0.0.0.0/0 | web app |
| 8080 | 0.0.0.0/0 | API called by the browser |
| 80/443 | 0.0.0.0/0 | optional, if a reverse proxy is added |

Port 5000 (model) is **not** opened; it is reachable only inside the Docker network.
Set `API_BASE_URL=http://<EC2-IP>:8080` and `CORS_ORIGINS=http://<EC2-IP>:4200` in `.env` on the server.

![Live app on EC2](docs/screenshots/ec2-live.png)
![Security Group](docs/screenshots/ec2-security-group.png)

## 7. Ansible (configuration management)
```bash
cd ansible
ansible-galaxy collection install -r requirements.yml
ansible-playbook install_monitoring.yml
```
Installs and verifies htop, curl and net-tools in all three containers (apt on Debian, apk on Alpine).
A second run must report `changed=0` (idempotent).

![Ansible run](docs/screenshots/ansible-run.png)

## 8. Paper
Manuscript (Springer Nature template): `paper/Journal_Manuscript.pdf`, source in `paper/`.
Link: _Overleaf/GitHub link_. Base paper: Fariha, N. & Rahaman, M. (2026), Zenodo,
doi:10.5281/zenodo.24025226.
Cite as: Rafiq, S. (2026). *Hotel booking cancellation: value-aware decisions and recalibration, with a
reproducible DevOps pipeline*. Air University Islamabad.
