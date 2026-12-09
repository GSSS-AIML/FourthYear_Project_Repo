from flask import Flask, render_template,request,make_response, session
import mysql.connector
import sys
import random
import os
# import pandas as pd
import numpy as np
import json  #json request
from werkzeug.utils import secure_filename
import numpy as np
import cv2
import glob
from flask import Flask, render_template, redirect, request, url_for, send_file, session
from flask import Flask, render_template,request,make_response
from flask import jsonify, json
from werkzeug.utils import secure_filename
from processing import *
from forensic_analysis import perform_full_forensic_analysis
from PIL import Image
from PIL import Image
try:
    import google.generativeai as genai
except Exception:
    genai = None

# ---- Spam classifier (local ModernBERT, model/ folder) ----
# NOTE: model.safetensors on disk is CORRUPTED (truncated header: only layers
# 0-9 of 22 listed; tensor bytes contain NaNs). Loading it yields NaN logits.
# predict_spam therefore REFUSES to guess and raises, so /spamajax returns a
# clear 500 ("model file is corrupted") instead of a fake Spam/Ham answer.
# FIX: re-export from training (see train.py step 10/11) and copy the fresh
# final_model_fp32/model.safetensors + config.json + tokenizer files here.
SPAM_MODEL_DIR = os.path.join(os.path.dirname(os.path.abspath(__file__)), "model")
_spam_tokenizer = None
_spam_model = None

def get_spam_model():
    """Lazy-load tokenizer + ModernBERT spam classifier (CPU). Cached after first load."""
    global _spam_tokenizer, _spam_model
    if _spam_model is not None:
        return _spam_tokenizer, _spam_model
    import torch
    from transformers import AutoTokenizer, AutoModelForSequenceClassification
    _spam_tokenizer = AutoTokenizer.from_pretrained(SPAM_MODEL_DIR, local_files_only=True)
    _spam_model = AutoModelForSequenceClassification.from_pretrained(
        SPAM_MODEL_DIR, local_files_only=True, dtype=torch.float32)
    _spam_model.eval()
    _spam_model.to("cpu")
    # Corruption guard: a healthy classifier must produce finite logits.
    with torch.no_grad():
        probe = _spam_tokenizer("hello world, this is a test message", return_tensors="pt")
        logits = _spam_model(**probe).logits
        if not bool(torch.isfinite(logits).all()):
            _spam_tokenizer, _spam_model = None, None
            raise RuntimeError(
                "Spam model file is corrupted (NaN weights). Re-export model.safetensors from train.py.")
    return _spam_tokenizer, _spam_model


def predict_spam(text, max_length=128):
    """Returns (label, confidence_pct). Label is 'Spam' or 'Ham' (not spam)."""
    import torch
    tokenizer, model = get_spam_model()
    inputs = tokenizer(text, truncation=True, padding="max_length",
                       max_length=max_length, return_tensors="pt")
    with torch.no_grad():
        logits = model(input_ids=inputs["input_ids"],
                       attention_mask=inputs["attention_mask"]).logits.float()
    probs = torch.softmax(logits, dim=-1)[0]
    # train.py: target_names=["ham", "spam"] -> label 0=ham, 1=spam
    spam_prob = float(probs[1])
    label = "Spam" if spam_prob >= 0.5 else "Normal"
    confidence = round((spam_prob if label == "Spam" else float(probs[0])) * 100, 1)
    return label, confidence
import json
import base64
import io
from datetime import date
import numpy as np
from PIL import Image, ImageOps
import ssl

ssl._create_default_https_context = ssl._create_stdlib_context

def encode_image(image_path):
    with open(image_path, "rb") as image_file:
        return base64.b64encode(image_file.read()).decode("utf-8")


def call_gemini_image_prompt(prompt_text, image_base64):
    if genai is None:
        raise RuntimeError("google-generativeai is not installed.")

    api_key = "your_google_api_key_here"
    genai.configure(api_key=api_key)

    model = genai.GenerativeModel("gemini-3.6-flash")
    response = model.generate_content([
        prompt_text,
        {
            "inline_data": {
                "mime_type": "image/jpeg",
                "data": image_base64,
            }
        }
    ])

    if hasattr(response, "text") and response.text:
        return response.text

    if hasattr(response, "candidates") and response.candidates:
        parts = response.candidates[0].content.parts
        return "".join(getattr(part, "text", "") for part in parts)

    raise RuntimeError("Gemini returned no usable content.")


app = Flask(__name__)
app.secret_key = 'Qazwsx@123'


@app.route('/')
def index():
    return render_template('index.html')

@app.route('/index')
def index1():
    return render_template('index.html')

@app.route('/twoform')
def twoform():
    return render_template('twoform.html')

@app.route('/preindex')
def preindex():
    return render_template('preindex.html')


@app.route('/video')
def video():
    return render_template('video.html')

@app.route('/login')
def login():
    return render_template('login.html')


@app.route('/register')
def register():
    return render_template('register.html')

@app.route('/graph')
def graph():
    return render_template('graph.html')

@app.route('/forgot')
def forgot():
    return render_template('forgot.html')

@app.route('/mainpage')
def mainpage():
    return render_template('mainpage.html')

@app.route('/spam')
def spam():
    return render_template('spam.html')


@app.route('/spamajax', methods=['POST'])
def spamajax():
    text = (request.form.get('spam_text') or request.values.get('spam_text') or '').strip()
    if not text:
        return make_response(json.dumps("Please enter some text first."), 400)
    if len(text) > 5000:
        return make_response(json.dumps("Text too long (max 5000 characters)."), 400)
    try:
        label, confidence = predict_spam(text)
    except Exception as e:
        print("Spam prediction failed:", e, flush=True)
        msg = str(e)
        if "corrupt" in msg.lower() or "nan" in msg.lower():
            msg = "Spam model file is corrupted (re-export model.safetensors from train.py)."
        else:
            msg = "Spam model not available. Please try again later."
        return make_response(json.dumps(msg), 500)
    # Save to spam_history (never breaks the response)
    try:
        hconn = mysql.connector.connect(host='localhost', database='flaskbtdb', user='root', password='')
        hcur = hconn.cursor()
        hcur.execute(
            "INSERT INTO spam_history (Email, TextSnippet, Result, Accuracy, CreatedAt) VALUES (%s, %s, %s, %s, NOW())",
            (session.get('user_email', ''), text[:500], label, str(confidence)),
        )
        hconn.commit()
        hcur.close()
        hconn.close()
    except Exception as e:
        print("Spam history save failed:", e, flush=True)
    return make_response(json.dumps(label + "," + str(confidence)))

@app.route('/history')
def history():
    email = session.get('user_email')
    if not email:
        return redirect(url_for('login'))
    rows = []
    spam_rows = []
    try:
        connection = mysql.connector.connect(host='localhost', database='flaskbtdb', user='root', password='')
        cursor = connection.cursor()
        cursor.execute(
            "SELECT Filename, Result, Accuracy, CreatedAt FROM history WHERE Email=%s ORDER BY CreatedAt DESC",
            (email,)
        )
        rows = cursor.fetchall()
        try:
            cursor.execute(
                "SELECT TextSnippet, Result, Accuracy, CreatedAt FROM spam_history WHERE Email=%s ORDER BY CreatedAt DESC",
                (email,)
            )
            spam_rows = cursor.fetchall()
        except Exception as e:
            print("Spam history load skipped:", e, flush=True)
        cursor.close()
        connection.close()
    except Exception as e:
        print("History load failed:", e, flush=True)
    return render_template('history.html', rows=rows, spam_rows=spam_rows)

# Interaction with the OS
import os, mysql.connector, random, string
os.environ['KMP_DUPLICATE_LIB_OK']='True'
import numpy as np
import cv2
import time
import sys
import warnings
warnings.filterwarnings("ignore")

UPLOAD_FOLDER = 'Uploaded_Files'
video_path = ""

detectOutput = []

im_size = 112
# std is used in conjunction with mean to summarize continuous data
mean = [0.485, 0.456, 0.406]
# provides the measure of dispersion of image grey level intensities
std = [0.229, 0.224, 0.225]

@app.route('/regdata', methods =  ['GET','POST'])
def regdata():    
    connection = mysql.connector.connect(host='localhost',database='flaskbtdb',user='root',password='')
    uname = request.args['uname']
    email = request.args['email']
    phn = request.args['phone']
    pssword = request.args['pswd']
    addr = request.args['addr']
    dob = request.args['dob']
    print(dob)
        
    cursor = connection.cursor()
    sq_query="select count(*) from userdata where Email='"+email+"'"
    cursor.execute(sq_query)
    data = cursor.fetchall()
    print("Query : "+str(sq_query), flush=True)
    rcount = int(data[0][0])
    if rcount>0:
        msg="Email already used. Try with different email"    
        resp = make_response(json.dumps(msg))
        return resp

    else:
        sql_Query = "insert into userdata values('"+uname+"','"+email+"','"+pssword+"','"+phn+"','"+addr+"','"+dob+"')"
        print(sql_Query)
        cursor.execute(sql_Query)
        connection.commit() 
        connection.close()
        cursor.close()
        msg="User Account Created Successfully"    
        resp = make_response(json.dumps(msg))
        return resp


"""LOGIN CODE """

@app.route('/logdata', methods=['GET', 'POST'])
def logdata():
    connection = mysql.connector.connect(host='localhost', database='flaskbtdb', user='root', password='')
    lgemail = request.args['email']
    lgpssword = request.args['password']
    
    cursor = connection.cursor()
    sq_query = "SELECT COUNT(*) FROM userdata WHERE Email=%s AND Pswd=%s"
    cursor.execute(sq_query, (lgemail, lgpssword))
    data = cursor.fetchone()
    cursor.close()
    connection.close()

    if data[0] > 0:
        session['user_email'] = lgemail  # Save email in session
        msg = "Success"
    else:
        msg = "Failure"

    resp = make_response(json.dumps(msg))
    return resp




def is_grey_scale(img_path):
    img = Image.open(img_path).convert('RGB')
    w, h = img.size
    for i in range(w):
        for j in range(h):
            r, g, b = img.getpixel((i,j))
            if r != g != b: 
                return False
    return True       

@app.route('/uploadajax', methods = ['POST'])
def upldfile():
    print("request :"+str(request), flush=True)
    if request.method == 'POST':
        
    
        prod_mas = request.files['first_image']
        #print(prod_mas)
        filename = secure_filename(prod_mas.filename)
        prod_mas.save(os.path.join("D:\\Upload\\", filename))

        # Web-accessible copy of the original for the history page
        # (timestamped to avoid collisions between uploads)
        hist_filename = time.strftime('%Y%m%d_%H%M%S_') + filename
        try:
            os.makedirs(os.path.join("static", "uploads"), exist_ok=True)
            prod_mas.stream.seek(0)
            prod_mas.save(os.path.join("static", "uploads", hist_filename))
        except Exception as e:
            print("History copy not saved:", e, flush=True)
            hist_filename = filename

        #csv reader
        fn = os.path.join("D:\\Upload\\", filename)
        os.system("python blockmanager.py -i a.jpg -o metadata/" )


        count = 0
        #diseaselist=os.listdir('static/Dataset')
        #print(diseaselist)
        width = 400
        height = 400
        dim = (width, height)
        ci=cv2.imread("D:\\Upload\\"+ filename)
        gray = cv2.cvtColor(ci, cv2.COLOR_BGR2GRAY)
        cv2.imwrite("static/Grayscale/"+filename,gray)
        gray = cv2.cvtColor(ci, cv2.COLOR_BGR2GRAY)
        cv2.imwrite("static/Grayscale/"+filename,gray)
        #cv2.imshow("org",gray)
        #cv2.waitKey()

        thresh = cv2.cvtColor(ci, cv2.COLOR_BGR2HSV)
        cv2.imwrite("static/Threshold/"+filename,thresh)
        thresh = cv2.cvtColor(ci, cv2.COLOR_BGR2HSV)
        cv2.imwrite('thresh.jpg',thresh)
        val=os.stat("D:\\Upload\\"+ filename).st_size
        #cv2.imshow("org",thresh)
        #cv2.waitKey()

        lower_green = np.array([34, 177, 76])
        upper_green = np.array([255, 255, 255])
        hsv_img = cv2.cvtColor(ci, cv2.COLOR_BGR2HSV)
        binary = cv2.inRange(hsv_img, lower_green, upper_green)
        cv2.imwrite("static/Binary/"+filename,gray)
        #cv2.imshow("org",binary)
        #cv2.waitKey()
        
        # ============ FORENSIC ANALYSIS (Frequency + Forensic Features) ============
        # Perform FFT, ELA, and Noise analysis as per client requirements
        print("Performing forensic analysis...", flush=True)
        forensic_results = perform_full_forensic_analysis(fn, filename, static_folder="static")
        print(f"Forensic analysis complete. Score: {forensic_results.get('overall_score', 'N/A')}", flush=True)
        # ============ END FORENSIC ANALYSIS ============
        
        # Encode the image to base64
        image_base64 = encode_image(fn)

        prompt_text = (
            "You are an expert in digital image forensics.\n\n"
            "Analyze the image carefully and classify it as one of the following:\n"
            "- 'Real' if the image is a genuine photograph taken by a camera.\n"
            "- 'AI Generated' if the image was created using artificial intelligence or generative models (such as GANs, DALL·E, Midjourney, or similar).\n\n"
            "Focus on details like:\n"
            "- Inconsistencies in facial features, hands, eyes, or backgrounds\n"
            "- Unnatural textures or lighting\n"
            "- Repeated patterns or distortions\n\n"
            "Return your response in the following JSON format with all three keys present:\n"
            "{\n"
            "  \"image_type\": \"Real Image\" or \"AI Generated Image\",\n"
            "  \"confidence\": \"Your confidence in this classification as a plain number from 80 to 100 with no percent sign commas or other characters\",\n"
            "  \"description\": \"Brief explanation of why the image was classified as such, based on visual cues without commas or any special character.\"\n"
            "}\n\n"
            "Return ONLY the JSON. Do not include any additional comments or explanations."
        )
        response_text = call_gemini_image_prompt(prompt_text, image_base64)

        # Extracting and cleaning the response
        cleaned_data = json.loads(response_text[response_text.find("{"):response_text.rfind("}") + 1])
        image_type = cleaned_data['image_type']
        imgdes = cleaned_data['description']
        confraw = cleaned_data.get('confidence', cleaned_data.get('accuracy', ''))
        confstr = str(confraw).strip()
        imgacc = ''.join(ch for ch in confstr if ch.isdigit() or ch == '.')
        if not imgacc:
            lowered = confstr.lower()
            if 'high' in lowered:
                imgacc = 'High'
            elif 'medium' in lowered or 'moderate' in lowered:
                imgacc = 'Medium'
            elif 'low' in lowered:
                imgacc = 'Low'
        else:
            try:
                if '.' in imgacc and 0 < float(imgacc) <= 1:
                    imgacc = str(round(float(imgacc) * 100))
            except ValueError:
                pass
        imgacc = imgacc.replace(',', ' ')
        print("confidence raw:", repr(confraw), "->", repr(imgacc), flush=True)
        
        try:
            import smtplib
            # creates SMTP session 
            s = smtplib.SMTP('smtp.gmail.com', 587) 

            # start TLS for security 
            s.starttls() 

            # Authentication 
            s.login("ekanthshaiva4612@gmail.com", "sxflnmynlempogwq")
            lgemail = session.get('user_email', 'dirediffusion@gmail.com')

            print(lgemail, flush=True)        
            #strval = ""

            # message to be sent 
            strval = "Uploaded video is  "+image_type
            print(strval)

            # sending the mail 
            s.sendmail("ekanthshaiva4612@gmail.com", lgemail, strval) 

            # terminating the session 
            s.quit()
        except:
            print("Mail Not Sent")

        op=''
        mask=''
        acc=""
        flist=[]
        '''
        image = ImageOps.fit(fn, (48,48), Image.ANTIALIAS)
        img_array = img_to_array(image)
        new_arr = img_array/255
        test = []
        test.append(new_arr)
        test = np.array(test)
        y = model.predict(test)
        if y[0] <= 0.5:
            op="Real"
        else:
            op="AI Generated"
        '''
        op=image_type
        acc=imgacc

        # Save to history table (per logged-in user; never breaks the response)
        try:
            hconn = mysql.connector.connect(host='localhost', database='flaskbtdb', user='root', password='')
            hcur = hconn.cursor()
            hcur.execute(
                "INSERT INTO history (Email, Filename, Result, Accuracy, CreatedAt) VALUES (%s, %s, %s, %s, NOW())",
                (session.get('user_email', ''), hist_filename, image_type, imgacc)
            )
            hconn.commit()
            hcur.close()
            hconn.close()
        except Exception as e:
            print("History save failed:", e, flush=True)

            
        msg=op+","+filename+","+str(acc)+","+imgdes
        print(msg)        
        
        resp = make_response(json.dumps(msg))
        return resp



  
    
if __name__ == '__main__':
    app.run(host='0.0.0.0',debug=True)






