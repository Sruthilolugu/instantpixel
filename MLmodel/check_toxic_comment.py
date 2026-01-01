import sys
import os
import pickle

BASE_DIR = os.path.dirname(os.path.abspath(__file__))

with open(os.path.join(BASE_DIR, "toxicity_classifier.pkl"), "rb") as f:
    model = pickle.load(f)
with open(os.path.join(BASE_DIR, "tfidf_vectorizer_new.pkl"), "rb") as f:
    tfidf = pickle.load(f)

if len(sys.argv) < 2:
    print("Error: No comment provided.")
    sys.exit(1)

comment = sys.argv[1]
vector = tfidf.transform([comment])
proba = model.predict_proba(vector)[0][1]

if proba >= 0.7:
    severity = "severe-toxic"
elif proba >= 0.5:
    severity = "toxic"
elif proba >= 0.4:
    severity = "insult"
else:
    severity = "safe"

print(severity)