!pip install -q -U transformers datasets huggingface_hub accelerate scikit-learn matplotlib seaborn

import inspect
import os
import numpy as np
import pandas as pd
import matplotlib.pyplot as plt
import seaborn as sns
import torch
import transformers
from huggingface_hub import hf_hub_download
from datasets import Dataset
from transformers import (
    AutoTokenizer, AutoModelForSequenceClassification,
    TrainingArguments, Trainer, EarlyStoppingCallback
)
from sklearn.model_selection import train_test_split
from sklearn.metrics import (
    accuracy_score, precision_recall_fscore_support,
    classification_report, confusion_matrix
)

from huggingface_hub import login
login(token="your_hf_token_here")
print("transformers version:", transformers.__version__)

CONFIG = {
    "model_id": "jhu-clsp/ettin-encoder-150m",
    "max_length": 128,
    "max_samples": 40000,
    "batch_size": 32,
    "epochs": 3,
    "lr": 2e-5,
    "output_dir": "./ettin150m_spam",
}

# ---- 1. download dataset ----
parquet_path = hf_hub_download(
    repo_id="M-Arjun/SpamShield-Datasets",
    filename="combined.parquet",
    repo_type="dataset",
)
df = pd.read_parquet(parquet_path)
eng = df[df["language"] == "English"][["text", "label"]].reset_index(drop=True)
eng = eng.dropna(subset=["text"]).drop_duplicates(subset=["text"])
print(f"English rows after cleanup: {len(eng)} | label balance:\n{eng['label'].value_counts()}")

# ---- 2. stratified subsample ----
if CONFIG["max_samples"] and len(eng) > CONFIG["max_samples"]:
    eng, _ = train_test_split(
        eng, train_size=CONFIG["max_samples"], stratify=eng["label"], random_state=42
    )
    eng = eng.reset_index(drop=True)
print(f"Using {len(eng)} rows for training")

# ---- 3. splits ----
train_df, temp_df = train_test_split(eng, test_size=0.2, stratify=eng["label"], random_state=42)
val_df, test_df = train_test_split(temp_df, test_size=0.5, stratify=temp_df["label"], random_state=42)
print(f"Train: {len(train_df)} | Val: {len(val_df)} | Test: {len(test_df)}")

# ---- 4. tokenizer + model (fp32 for stable training) ----
tokenizer = AutoTokenizer.from_pretrained(CONFIG["model_id"])
model = AutoModelForSequenceClassification.from_pretrained(CONFIG["model_id"], num_labels=2)

def tokenize_fn(batch):
    return tokenizer(batch["text"], truncation=True, padding="max_length", max_length=CONFIG["max_length"])

def to_hf_dataset(pdf):
    ds = Dataset.from_pandas(pdf[["text", "label"]].reset_index(drop=True))
    ds = ds.map(tokenize_fn, batched=True)
    ds = ds.rename_column("label", "labels")
    ds.set_format(type="torch", columns=["input_ids", "attention_mask", "labels"])
    return ds

train_ds = to_hf_dataset(train_df)
val_ds = to_hf_dataset(val_df)
test_ds = to_hf_dataset(test_df)

# ---- 5. metrics ----
def compute_metrics(eval_pred):
    logits, labels = eval_pred
    preds = np.argmax(logits, axis=-1)
    precision, recall, f1, _ = precision_recall_fscore_support(labels, preds, average="binary")
    acc = accuracy_score(labels, preds)
    return {"accuracy": acc, "precision": precision, "recall": recall, "f1": f1}

# ---- 6. training args (version-safe) ----
desired_args = dict(
    output_dir=CONFIG["output_dir"],
    eval_strategy="steps",
    eval_steps=200,
    save_strategy="steps",
    save_steps=200,
    logging_strategy="steps",
    logging_steps=50,
    per_device_train_batch_size=CONFIG["batch_size"],
    per_device_eval_batch_size=CONFIG["batch_size"] * 2,
    num_train_epochs=CONFIG["epochs"],
    learning_rate=CONFIG["lr"],
    weight_decay=0.01,
    warmup_steps=200,
    load_best_model_at_end=True,
    metric_for_best_model="f1",
    greater_is_better=True,
    fp16=torch.cuda.is_available(),   # mixed-precision training only, weights stay fp32
    report_to="none",
    save_total_limit=2,
)

valid_params = set(inspect.signature(TrainingArguments.__init__).parameters.keys())
if "eval_strategy" not in valid_params and "evaluation_strategy" in valid_params:
    desired_args["evaluation_strategy"] = desired_args.pop("eval_strategy")
filtered_args = {k: v for k, v in desired_args.items() if k in valid_params}
dropped = set(desired_args) - set(filtered_args)
if dropped:
    print(f"Note: dropped unsupported TrainingArguments for this version: {dropped}")

args = TrainingArguments(**filtered_args)

trainer = Trainer(
    model=model,
    args=args,
    train_dataset=train_ds,
    eval_dataset=val_ds,
    compute_metrics=compute_metrics,
    callbacks=[EarlyStoppingCallback(early_stopping_patience=2)],
)

# ---- 7. train ----
train_result = trainer.train()

# ---- 8. plot training curves ----
log_history = trainer.state.log_history
train_loss = [(l["step"], l["loss"]) for l in log_history if "loss" in l]
eval_loss = [(l["step"], l["eval_loss"]) for l in log_history if "eval_loss" in l]
eval_f1 = [(l["step"], l["eval_f1"]) for l in log_history if "eval_f1" in l]
eval_acc = [(l["step"], l["eval_accuracy"]) for l in log_history if "eval_accuracy" in l]

fig, axes = plt.subplots(1, 3, figsize=(18, 5))
if train_loss:
    steps, losses = zip(*train_loss)
    axes[0].plot(steps, losses)
    axes[0].set_title("Training Loss"); axes[0].set_xlabel("Step"); axes[0].set_ylabel("Loss")
if eval_loss:
    steps, losses = zip(*eval_loss)
    axes[1].plot(steps, losses, marker="o", color="orange")
    axes[1].set_title("Validation Loss"); axes[1].set_xlabel("Step"); axes[1].set_ylabel("Loss")
if eval_f1 and eval_acc:
    steps, f1s = zip(*eval_f1)
    _, accs = zip(*eval_acc)
    axes[2].plot(steps, f1s, marker="o", label="F1")
    axes[2].plot(steps, accs, marker="s", label="Accuracy")
    axes[2].set_title("Validation Metrics"); axes[2].set_xlabel("Step"); axes[2].legend()
plt.tight_layout()
plt.savefig("training_curves.png", dpi=150)
plt.show()

# ---- 9. test evaluation (using the fp32 model, before any quantization) ----
test_preds = trainer.predict(test_ds)
y_pred = np.argmax(test_preds.predictions, axis=-1)
y_true = test_preds.label_ids

print("\n=== TEST SET RESULTS (fp32) ===")
print(f"Accuracy: {accuracy_score(y_true, y_pred):.4f}")
print(classification_report(y_true, y_pred, target_names=["ham", "spam"]))

cm = confusion_matrix(y_true, y_pred)
plt.figure(figsize=(6, 5))
sns.heatmap(cm, annot=True, fmt="d", cmap="Blues", xticklabels=["ham", "spam"], yticklabels=["ham", "spam"])
plt.title("Test Set Confusion Matrix (fp32)")
plt.ylabel("True"); plt.xlabel("Predicted")
plt.savefig("confusion_matrix.png", dpi=150)
plt.show()

# ---- 10. save fp32 model ----
fp32_dir = f"{CONFIG['output_dir']}/final_model_fp32"
trainer.save_model(fp32_dir)
tokenizer.save_pretrained(fp32_dir)
fp32_size_mb = sum(os.path.getsize(os.path.join(fp32_dir, f)) for f in os.listdir(fp32_dir) if f.endswith((".bin", ".safetensors"))) / (1024**2)
print(f"\nfp32 model saved to {fp32_dir} (~{fp32_size_mb:.1f} MB)")

# ---- 11. export fp16 version (post-training, load-time cast — training stays stable fp32) ----
fp16_dir = f"{CONFIG['output_dir']}/final_model_fp16"
fp16_model = AutoModelForSequenceClassification.from_pretrained(fp32_dir, torch_dtype=torch.float16)
fp16_model.save_pretrained(fp16_dir)
tokenizer.save_pretrained(fp16_dir)
fp16_size_mb = sum(os.path.getsize(os.path.join(fp16_dir, f)) for f in os.listdir(fp16_dir) if f.endswith((".bin", ".safetensors"))) / (1024**2)
print(f"fp16 model saved to {fp16_dir} (~{fp16_size_mb:.1f} MB)")

# ---- 12. sanity-check fp16 accuracy hasn't degraded ----
fp16_model.eval()
fp16_model.to("cuda" if torch.cuda.is_available() else "cpu")

def evaluate_fp16(dataset, model, batch_size=32):
    device = next(model.parameters()).device
    all_preds, all_labels = [], []
    for i in range(0, len(dataset), batch_size):
        batch = dataset[i:i + batch_size]
        input_ids = batch["input_ids"].to(device)
        attn_mask = batch["attention_mask"].to(device)
        with torch.no_grad():
            logits = model(input_ids=input_ids, attention_mask=attn_mask).logits
        all_preds.extend(torch.argmax(logits, dim=-1).cpu().tolist())
        all_labels.extend(batch["labels"].tolist())
    return all_preds, all_labels

fp16_preds, fp16_labels = evaluate_fp16(test_ds, fp16_model)
print("\n=== TEST SET RESULTS (fp16 export) ===")
print(f"Accuracy: {accuracy_score(fp16_labels, fp16_preds):.4f}")
print(classification_report(fp16_labels, fp16_preds, target_names=["ham", "spam"]))