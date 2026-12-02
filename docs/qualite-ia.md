# Qualité des réécritures IA

## Contrôle réalisé sur les résumés présents

Le scrutin `VTANR5L17V7581` porte sur l'amendement
`AMANR5L17PO838901BTC2915P0D1N001158`. Son dispositif officiel prévoit d'avoir
bénéficié de soins palliatifs **ou de se les être vu proposer**. Le résumé ancien
enregistré dans la base parle d'un accompagnement effectif sans mentionner cette
alternative ; il suit l'exposé des motifs plutôt que le dispositif. Il ne restitue
donc pas fidèlement cette condition. Sa partie consacrée au dossier s'interrompt
en outre au milieu d'une phrase. Ce constat concerne ce résumé existant ; il ne
constitue pas une évaluation du modèle après modification.

Un essai local avec `qwen2.5:1.5b-instruct` et le dispositif accompagné de son
exposé a bien repris l'alternative « ou », mais a aussi affirmé à tort qu'un
accompagnement effectif était indispensable. La consigne seule ne suffit donc pas.
La génération résume désormais uniquement le dispositif, demande de conserver les
alternatives et refuse les réponses signalées comme tronquées par Ollama. Les
résumés anciens sont conservés avec une indication de provenance
incomplète. Un texte long est traité par morceaux sur toute sa longueur ; cela ne
garantit pas que la synthèse retienne tous les détails.

Un second essai sur ce dispositif seul avec le même modèle a encore omis l'option
« ou se l'être vu proposer ». Un contrôle a donc été ajouté : si le dispositif
contient « ou » et que le résumé ne le contient pas, la génération échoue au lieu
de publier ce résultat. Un nouvel essai a bien été refusé. Ce contrôle est limité :
la présence du mot « ou » ne prouve pas que les options sont fidèlement restituées.

## Évaluation avant publication de nouveaux résumés

Sur un échantillon représentatif de textes courts, longs et d'amendements, comparer
chaque résumé au document source identifié : chiffres et dates, conditions,
alternatives et exceptions ; différence entre proposition et droit en vigueur ;
distinction entre dispositif et motifs ; absence d'affirmations non sourcées ;
clarté et fin de texte complète. Inclure le scrutin ci-dessus comme cas de
régression. Noter séparément les contresens, omissions et formulations ambiguës.

Les tests automatisés vérifient notamment que la fin d'un document long est envoyée
au modèle et qu'une réponse tronquée est refusée. Ils ne peuvent pas remplacer une
lecture comparative humaine ni garantir la fidélité d'une réponse générée.
