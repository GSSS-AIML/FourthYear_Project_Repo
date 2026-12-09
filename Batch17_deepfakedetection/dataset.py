!pip install -q -U huggingface_hub pandas pyarrow scikit-learn

import os
import pandas as pd
from huggingface_hub import hf_hub_download, login
from sklearn.model_selection import train_test_split
from kaggle_secrets import UserSecretsClient

# auth via Kaggle Secret (change "HF_TOKEN" if your secret has a different name)
login(token=UserSecretsClient().get_secret("HF_TOKEN"))

MAX_SAMPLES = 40000
OUT_DIR = "./spam_english_40k"
os.makedirs(OUT_DIR, exist_ok=True)

# download + English only
path = hf_hub_download(repo_id="M-Arjun/SpamShield-Datasets", filename="combined.parquet", repo_type="dataset")
df = pd.read_parquet(path, filters=[("language", "==", "English")], columns=["text", "label"])
eng = df.dropna(subset=["text"]).drop_duplicates(subset=["text"]).reset_index(drop=True)
print(f"English rows after cleanup: {len(eng)}")

# same stratified 40k subsample (seed 42)
if len(eng) > MAX_SAMPLES:
    eng, _ = train_test_split(eng, train_size=MAX_SAMPLES, stratify=eng["label"], random_state=42)
    eng = eng.reset_index(drop=True)

# same 80/10/10 split (seed 42)
train_df, temp_df = train_test_split(eng, test_size=0.2, stratify=eng["label"], random_state=42)
val_df, test_df = train_test_split(temp_df, test_size=0.5, stratify=temp_df["label"], random_state=42)

# save as CSV
eng.to_csv(f"{OUT_DIR}/full_40k.csv", index=False, encoding="utf-8")
train_df.to_csv(f"{OUT_DIR}/train.csv", index=False, encoding="utf-8")
val_df.to_csv(f"{OUT_DIR}/val.csv", index=False, encoding="utf-8")
test_df.to_csv(f"{OUT_DIR}/test.csv", index=False, encoding="utf-8")

print(f"Saved to {OUT_DIR} | Train: {len(train_df)} | Val: {len(val_df)} | Test: {len(test_df)}")