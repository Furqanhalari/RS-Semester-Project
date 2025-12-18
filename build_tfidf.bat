@echo off
REM Quick script to build TF-IDF vectors
REM Make sure Python virtual environment is set up first!

echo Activating virtual environment...
call venv\Scripts\activate.bat

echo Building TF-IDF vectors...
python build_tfidf.py --config ../web/config.php --csv ../data/sample_articles.csv

echo.
echo Done! Press any key to exit...
pause >nul

