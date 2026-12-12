# Testé avec

[English version](tested-with.md)

Ce tableau se remplit à partir d'installations réelles, une ligne par combinaison hébergement, serveur mail et agent. Vous avez essayé une autre combinaison ? [Devenez bêta-testeur](beta.fr.md).

✅ fonctionne · ⚠️ fonctionne avec des réserves · ❌ ne fonctionne pas

| Hébergement | Type | Serveur mail | Agent | Version | Résultat | Testé par |
|---|---|---|---|---|---|---|
| O2Switch | Mutualisé, cPanel, archive zip | cPanel | ChatGPT (web et iPhone) | 0.4.0-alpha | ✅ Tout fonctionne, alertes comprises | mainteneur, déc. 2026 |
| O2Switch | Mutualisé, cPanel, archive zip | cPanel | Claude (claude.ai) | 0.4.0-alpha | ✅ Tout fonctionne sauf les alertes, que Claude ne gère pas encore | mainteneur, déc. 2026 |
| OVH | VPS Ubuntu 24.04, Docker | Zimbra | ChatGPT | 0.5.1-alpha | ✅ Tout fonctionne, alertes comprises | mainteneur, déc. 2026 |

## Pas encore testé

On cherche en priorité :

- **Hébergeurs mutualisés** : OVH, Infomaniak, Hostinger, PlanetHoster, LWS, Ionos, et tout panneau Plesk.
- **Serveurs mail** : Postfix et Dovecot, Mailcow, Mail-in-a-Box, Stalwart.
- **Agents** : Le Chat, Grok, Claude Desktop, Claude Code, et tout autre client MCP avec OAuth.
- **Alertes dans Claude** (0.7.0-alpha) : par une routine ou un channel Claude Code ([claude.fr.md](claude.fr.md)).

Hors périmètre : Gmail et Microsoft 365, qui ont leurs connecteurs officiels.
