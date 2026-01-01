from flask import Flask, request, jsonify
from flask_cors import CORS
import pickle
import joblib
app = Flask(__name__)
# Enable CORS properly for all origins
CORS(app, origins="*", supports_credentials=True)
with open('./MLmodel/tfidf_vectorizer.pkl', 'rb') as f:
    tfidf = pickle.load(f)

model = joblib.load('./MLmodel/toxicity_classifier.pkl')

@app.route('/predict_comment', methods=['POST'])
def predict_comment():
    data = request.json
    comment = data.get('comment', '')
    if not comment:
        return jsonify({'message': 'No comment provided'}), 400

    vector = tfidf.transform([comment])
    prediction = model.predict(vector)[0]
    proba = model.predict_proba(vector)[0][1]
    status = 'warning' if prediction == 1 else 'success'
    message = ('You entered an abusive/toxic word, do you still want to post?'
               if prediction == 1 else 'Posted successfully')
    return jsonify({'status': status, 'message': message, 'confidence': proba})

@app.route('/predict_comment', methods=['GET'])
def predict_comment_get():
    return "Predict Comment API is running. Use POST to check toxicity."

if __name__ == '__main__':
    app.run(debug=True, host='0.0.0.0', port=5050)
