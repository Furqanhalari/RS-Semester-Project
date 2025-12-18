@echo off
REM Setup Python environment for TF-IDF builder

echo Setting up Python environment...
echo.

echo Creating virtual environment...
python -m venv venv

echo.
echo Activating virtual environment...
call venv\Scripts\activate.bat

echo.
echo Installing dependencies...
pip install -r requirements.txt

echo.
echo Setup complete!
echo.
echo To build TF-IDF vectors, run: build_tfidf.bat
echo Or manually: venv\Scripts\activate.bat ^&^& python build_tfidf.py --config ../web/config.php --csv ../data/sample_articles.csv
echo.
pause

