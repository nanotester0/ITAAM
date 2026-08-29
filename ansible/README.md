# ITAAM Ansible

Ubuntu **26.04 LTS (Resolute)** automation for this repository.

| Playbook | What it does |
|---|---|
| `playbooks/site.yml` | Provision OS → configure PostgreSQL 16, Redis, PHP 8.3, Nginx → deploy the app |
| `playbooks/provision.yml` | User, packages, chrony, fail2ban, UFW |
| `playbooks/configure.yml` | Data plane + PHP-FPM + Nginx + Node.js |
| `playbooks/deploy.yml` | Release directory, SPA build, Composer/Artisan when present |
| `playbooks/docker.yml` | Docker Engine + Compose `postgres`/`redis`/`vault` |

Full walkthrough: [`docs/07-ansible-ubuntu-26.04.md`](../docs/07-ansible-ubuntu-26.04.md).

```bash
cd ansible
ansible-galaxy collection install -r requirements.yml
cp group_vars/all.vault.yml.example group_vars/all.vault.yml
# edit passwords, then:
ansible-vault encrypt group_vars/all.vault.yml
ansible-playbook playbooks/site.yml -i inventories/staging/hosts.yml --ask-vault-pass
```
