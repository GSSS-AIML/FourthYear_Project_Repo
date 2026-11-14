# NeuroStudy

NeuroStudy processes NeuroSky EEG session exports, extracts window-level
features, trains a baseline activity classifier, evaluates performance, and
generates a session dashboard with interactive study feedback.

## Batch 10 team

- Aditi
- Siri N Murthy
- Spoorthi KS
- Trupthi HP

## Setup

```bash
make setup
```

Add the EEG `.xlsx` session files to `data/raw/`. Edit
`config/activity_map.json` to map each workbook filename (without `.xlsx`) to
its activity, then run:

```bash
make pipeline
```

The pipeline writes intermediate data to `data/processed/`, model files to
`models/`, and reports and the generated dashboard to `reports/`. To start the
live dashboard, set `GROQ_API_KEY` in the local, Git-ignored `.env` file and
run:

```bash
make dashboard
```

Open [http://localhost:8765/](http://localhost:8765/) while the server is
running. The interactive chat sends the generated session summary and chat
messages to the Groq API. Do not use it with data you are not permitted to
share with that service.

## Privacy and interpretation

Participant workbooks, processed data, local participant/activity mappings,
generated models and reports, virtual environments, and `.env` credentials are
excluded from Git. Do not commit participant data or API keys.

Focus, distraction, fatigue, and retention values are experimental heuristics,
not validated EEG assessments. They must not be used for medical or diagnostic
claims.
